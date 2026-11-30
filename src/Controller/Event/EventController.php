<?php

namespace App\Controller\Event;

use App\Entity\Event\Event;
use App\Entity\User;
use App\Form\Event\EventType;
use App\Recurrence\Plan\ChangeType;
use App\Recurrence\Plan\FieldChange;
use App\Recurrence\Plan\OccurrenceChange;
use App\Recurrence\SeriesField;
use App\Recurrence\SeriesSynchronizer;
use App\Recurrence\SubscriberNotifier;
use App\Repository\Event\EventRepository;
use App\Repository\Event\TagRepository;
use App\Slug\EventLinkResolver;
use App\Slug\SlugGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/event', name: 'event_event')]
class EventController extends AbstractController
{
    #[Route('/index', name: '_index')]
    public function index(
        Request         $request,
        EventRepository $eventRepository,
        TagRepository   $tagRepository
    ): Response
    {
        $tagName = $request->query->get('tag');
        $tag = $tagRepository->findOneBy(['name' => $tagName]);

        $includeUnpublished = $this->isGranted('ROLE_EVENT_EDIT');

        return $this->renderEvents($request, 'event/event/index.html.twig', [
            'events' => $eventRepository->findByTag($tag, $tagRepository->findIsDefaultHide(), $includeUnpublished),
            'tags' => $tagRepository->findAll(),
            'tag' => $tag,
        ]);
    }

    #[Route('/past', name: '_past')]
    public function past(Request $request, EventRepository $eventRepository): Response
    {
        $years = $eventRepository->findPastYears();
        // Malformed input falls back to the latest year instead of failing
        $year = filter_var($request->query->get('year'), FILTER_VALIDATE_INT) ?: ($years[0] ?? null);

        return $this->renderEvents($request, 'event/event/past.html.twig', [
            'events' => $eventRepository->findPast($year, $this->isGranted('ROLE_EVENT_EDIT')),
            'years' => $years,
            'year' => $year,
        ]);
    }

    /**
     * Renders a page listing events in the view the visitor picked, see EventView.
     */
    private function renderEvents(Request $request, string $template, array $parameters): Response
    {
        $response = $this->render($template, $parameters + [
            'view' => EventView::fromRequest($request),
            'views' => EventView::cases(),
        ]);
        if ($cookie = EventView::remember($request)) {
            $response->headers->setCookie($cookie);
        }

        return $response;
    }

    #[Route('/new', name: '_new')]
    #[IsGranted('ROLE_EVENT_EDIT')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $event = new Event();
        $event->published = false;
        $form = $this->createForm(EventType::class, $event);
        $form->add('Save', SubmitType::class, ['label' => t('Save')]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($event);
            $entityManager->flush();

            return $this->redirectToRoute('event_event_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('event/event/new.html.twig', [
            'event' => $event,
            'form' => $form,
        ]);
    }

    /**
     * /event/{slug} for an event or series, /event/{slug}/{date} for one occurrence of a series.
     * Comes after every fixed page under /event/, which is also why those words can't be slugs.
     */
    #[Route('/{slug}/{date}', name: '_show', requirements: ['slug' => SlugGenerator::PATTERN, 'date' => '\d{4}-\d{2}-\d{2}(?:-\d{4})?'], defaults: ['date' => null], priority: -10)]
    public function show(string $slug, ?string $date, EventLinkResolver $resolver): Response
    {
        $link = $resolver->resolve($slug, $date);
        if ($link->redirect !== null) {
            return $this->redirectToRoute('event_event_show', $link->redirect, $link->permanent ? Response::HTTP_MOVED_PERMANENTLY : Response::HTTP_FOUND);
        }
        $event = $link->event;
        if ($event === null || (!$event->published && !$this->isGranted('ROLE_EVENT_EDIT'))) {
            throw $this->createNotFoundException();
        }

        return $this->render('event/event/show.html.twig', [
            'event' => $event,
        ]);
    }

    /**
     * The event page before it had a readable link.
     */
    #[Route('/{id}/show', name: '_show_by_id', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showById(Event $event): Response
    {
        return $this->redirectToRoute('event_event_show', $event->routeParameters(), Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/{id}/edit', name: '_edit')]
    #[IsGranted('ROLE_EVENT_EDIT')]
    public function edit(
        Request                $request,
        Event                  $event,
        EntityManagerInterface $entityManager,
        SubscriberNotifier     $notifier,
    ): Response
    {
        $before = self::snapshot($event);
        $form = $this->createForm(EventType::class, $event);
        $form->add('Save', SubmitType::class, ['label' => t('Save')]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Whatever is changed here no longer follows the series
            if ($series = $event->recurringEvent) {
                $event->markOverridden(...array_filter(
                    SeriesField::cases(),
                    fn(SeriesField $field) => $field->read($event) !== $before[$field->value],
                ));
                // Rescheduled: subscription dates still following the series move along with the start
                if ($event->occurrenceStart !== null && $event->isOverridden(SeriesField::Schedule)) {
                    foreach ([SeriesField::SubscriptionOpenDate, SeriesField::SubscriptionDeadline] as $field) {
                        if (!$event->isOverridden($field)) {
                            $field->apply($series, $event->occurrenceStart, $event);
                        }
                    }
                }
            }
            $entityManager->flush();

            // Subscribers hear about a new date, time or location, as they do for series edits
            $changes = [];
            foreach (SeriesField::cases() as $field) {
                if ($field->concernsSubscribers() && $field->read($event) !== $before[$field->value]) {
                    $changes[] = new FieldChange($field, $before[$field->value], $field->read($event));
                }
            }
            $change = new OccurrenceChange(ChangeType::Update, $event, $event->occurrenceStart ?? $event->startDate, $changes);
            if (!$event->isCancelled() && $event->isNotPastStartDate() && $change->notifiesSubscribers()) {
                $notifier->notify($change);
                $this->addFlash('success', t('Saved. {count, plural, one {# subscriber was} other {# subscribers were}} emailed about the change.', ['count' => count($change->recipients())]));
            }

            return $this->redirectToRoute('event_event_show', $event->routeParameters(), Response::HTTP_SEE_OTHER);
        }

        return $this->render('event/event/edit.html.twig', [
            'event' => $event,
            'form' => $form,
            // The slot plays no part in who is emailed; the start date is empty when it was cleared in the form
            'notified_count' => count(new OccurrenceChange(ChangeType::Update, $event, $event->startDate ?? new \DateTimeImmutable())->recipients()),
        ]);
    }

    #[Route('/{id}/publish', name: '_publish', methods: ['POST'])]
    #[IsCsrfTokenValid('event-publish')]
    #[IsGranted('publish', subject: 'event')]
    public function publish(Event $event, EntityManagerInterface $entityManager): Response
    {
        $event->published = true;
        if ($event->recurringEvent !== null) {
            $event->markOverridden(SeriesField::Published);
        }
        $entityManager->flush();

        $this->addFlash('success', t('Event "{event}" has been published.', ['event' => (string) $event]));
        return $this->redirectToRoute('event_event_show', $event->routeParameters());
    }

    #[Route('/{id}/unpublish', name: '_unpublish', methods: ['POST'])]
    #[IsCsrfTokenValid('event-publish')]
    #[IsGranted('unpublish', subject: 'event')]
    public function unpublish(Event $event, EntityManagerInterface $entityManager): Response
    {
        $event->published = false;
        if ($event->recurringEvent !== null) {
            $event->markOverridden(SeriesField::Published);
        }
        $entityManager->flush();

        $this->addFlash('success', t('Event "{event}" has been moved to draft.', ['event' => (string) $event]));
        return $this->redirectToRoute('event_event_show', $event->routeParameters());
    }

    #[Route('/{id}/delete', name: '_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('event-delete')]
    #[IsGranted('ROLE_EVENT_EDIT')]
    public function delete(Event $event, EventRepository $repository): Response
    {
        $repository->remove($event);

        $this->addFlash('success', t('Deleted event "{event}"', ['event' => (string) $event]));
        return $this->redirectToRoute('event_event_index');
    }

    /**
     * Cancels the event: it stays visible, subscribing is closed and subscribers are emailed.
     */
    #[Route('/{id}/cancel', name: '_cancel', methods: ['POST'])]
    #[IsGranted('ROLE_EVENT_EDIT')]
    public function cancel(
        Request                $request,
        Event                  $event,
        EntityManagerInterface $entityManager,
        SubscriberNotifier     $notifier,
    ): Response
    {
        $this->denyUnlessCsrf($request, 'event-cancel-' . $event->id);
        if (!$event->isCancelled()) {
            $change = new OccurrenceChange(ChangeType::Cancel, $event, $event->occurrenceStart ?? $event->startDate);
            SeriesSynchronizer::cancel($event);
            $entityManager->flush();
            if ($change->notifiesSubscribers()) {
                $notifier->notify($change);
            }
        }

        $this->addFlash('success', t('Event "{event}" has been cancelled.', ['event' => (string) $event]));
        return $this->redirectToRoute('event_event_show', $event->routeParameters(), Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/restore', name: '_restore', methods: ['POST'])]
    #[IsGranted('ROLE_EVENT_EDIT')]
    public function restore(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        $this->denyUnlessCsrf($request, 'event-restore-' . $event->id);
        $event->cancelledAt = null;
        $entityManager->flush();

        $this->addFlash('success', t('Event "{event}" is no longer cancelled.', ['event' => (string) $event]));
        return $this->redirectToRoute('event_event_show', $event->routeParameters(), Response::HTTP_SEE_OTHER);
    }

    /**
     * Drops the event's customisations, so it follows its series again.
     */
    #[Route('/{id}/reset', name: '_reset', methods: ['POST'])]
    #[IsGranted('ROLE_EVENT_RECURRING')]
    public function reset(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        $this->denyUnlessCsrf($request, 'event-reset-' . $event->id);
        $series = $event->recurringEvent;
        if ($series === null || $event->occurrenceStart === null) {
            throw $this->createNotFoundException('This event is not an occurrence of a series');
        }
        foreach ($event->getOverriddenFields() as $field) {
            $field->apply($series, $event->occurrenceStart, $event);
        }
        $event->overriddenFields = [];
        $entityManager->flush();

        $this->addFlash('success', t('Event "{event}" follows its series again.', ['event' => (string) $event]));
        return $this->redirectToRoute('event_event_show', $event->routeParameters(), Response::HTTP_SEE_OTHER);
    }

    /**
     * Takes the event out of its series, as a standalone event. The series skips its date from now on.
     */
    #[Route('/{id}/detach', name: '_detach', methods: ['POST'])]
    #[IsGranted('ROLE_EVENT_RECURRING')]
    public function detach(Request $request, Event $event, EntityManagerInterface $entityManager): Response
    {
        $this->denyUnlessCsrf($request, 'event-detach-' . $event->id);
        if ($series = $event->recurringEvent) {
            SeriesSynchronizer::release($event);
            $series->removeEvent($event);
            $event->detachedFrom = $series;
            $event->overriddenFields = [];
            $entityManager->flush();
            $this->addFlash('success', t('Event "{event}" is now separate from "{series}".', ['event' => (string) $event, 'series' => (string) $series]));
        }

        return $this->redirectToRoute('event_event_show', $event->routeParameters(), Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }

    /**
     * @return array<string, mixed> series field values keyed by field
     */
    private static function snapshot(Event $event): array
    {
        $values = [];
        foreach (SeriesField::cases() as $field) {
            $values[$field->value] = $field->read($event);
        }

        return $values;
    }
}
