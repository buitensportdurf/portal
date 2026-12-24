<?php

namespace App\Entity;

use App\Entity\Helpers\EnableableTrait;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Ulid;

#[UniqueEntity(fields: ['username'], message: 'There is already an account with this username')]
// Registration deliberately does not check this (it would reveal which addresses have an account)
#[UniqueEntity(fields: ['email'], message: 'This email address is already in use', groups: ['profile'])]
#[ORM\Entity(repositoryClass: UserRepository::class)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use EnableableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.ulid_generator')]
    public private(set) ?Ulid $id = null;

    #[ORM\Column(unique: true)]
    public ?string $username = null;

    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    public ?string $password = null;

    #[ORM\Column(unique: true, nullable: true)]
    public ?string $email = null;

    #[ORM\Column]
    public ?string $name = null;

    #[ORM\Column(unique: true, nullable: true)]
    public ?string $apiKey = null;

    #[ORM\ManyToMany(targetEntity: Group::class, inversedBy: 'users')]
    private Collection $groups;

    /**
     * Guest access: only events open to guests, no profile, and none of their own or their groups'
     * roles. Guests who signed up for an event have no password and log in by emailed link;
     * former members (membershipEndedAt set) keep theirs, so switching them back on is all it takes.
     */
    #[ORM\Column]
    public bool $guest = false;

    /**
     * The file name of the profile photo in the private photo storage; see ProfilePhotos.
     */
    #[ORM\Column(length: 64, nullable: true)]
    public ?string $photoName = null;

    /**
     * When the owner clicked the link in the signup email, which proves the address is theirs.
     */
    #[ORM\Column(nullable: true)]
    public ?DateTimeImmutable $emailConfirmedAt = null;

    /**
     * Set when the membership ended (by the nightly check, or the committee on the user activation
     * page), which turned the account into a guest; cleared when it becomes a member account again.
     */
    #[ORM\Column(nullable: true)]
    public ?DateTimeImmutable $membershipEndedAt = null;

    /**
     * Left alone by app:members:sync, for accounts of people who are not in the administration
     * but should keep access (an honorary member, a technical account).
     */
    #[ORM\Column(options: ['default' => false])]
    public bool $membershipCheckExempt = false;

    /**
     * The relation number (Relatienummer) of this person in Conscribo. When set, the membership
     * check looks this relation up instead of the email address, so an admin can link someone
     * whose address differs. Filled in automatically when exactly one relation has the address.
     */
    #[ORM\Column(length: 32, nullable: true)]
    public ?string $conscriboCode = null {
        set(?string $value) {
            $value = trim((string) $value);
            $this->conscriboCode = $value === '' ? null : $value;
        }
    }

    /**
     * When and how the account was last activated; empty for accounts from before this was kept.
     */
    #[ORM\Column(nullable: true)]
    public ?DateTimeImmutable $activatedAt = null;

    #[ORM\Column(length: 16, nullable: true, enumType: ActivationMethod::class)]
    public ?ActivationMethod $activatedBy = null;

    /**
     * The last day they used the portal while logged in, kept by LastActiveListener. Only the day,
     * to tell unused accounts apart; null when not seen since this is kept (December 2026).
     */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?DateTimeImmutable $lastActiveOn = null;

    /**
     * The language for the site and emails; null until the person picks one or logs in.
     */
    #[ORM\Column(length: 5, nullable: true, enumType: Language::class)]
    public ?Language $locale = null;

    /**
     * Stored as the switched-off emails, so a new kind of email is on by default.
     *
     * @var list<string>
     */
    #[ORM\Column(options: ['default' => '[]'])]
    private array $disabledEmails = [];

    /**
     * @var list<EmailNotification>
     */
    public array $emailNotifications {
        get => array_values(array_filter(
            EmailNotification::cases(),
            fn(EmailNotification $notification) => !in_array($notification->value, $this->disabledEmails, true),
        ));
        set(array $value) {
            $this->disabledEmails = array_values(array_map(
                fn(EmailNotification $notification) => $notification->value,
                array_filter(EmailNotification::cases(), fn(EmailNotification $notification) => !in_array($notification, $value, true)),
            ));
        }
    }

    /**
     * Stored as the switched-on notifications, so push stays off until the member turns it on.
     *
     * @var list<string>
     */
    #[ORM\Column(options: ['default' => '[]'])]
    private array $enabledPush = [];

    /**
     * @var list<PushNotification>
     */
    public array $pushNotifications {
        get => array_values(array_filter(
            PushNotification::cases(),
            fn(PushNotification $notification) => in_array($notification->value, $this->enabledPush, true),
        ));
        set(array $value) {
            $this->enabledPush = array_values(array_map(fn(PushNotification $notification) => $notification->value, $value));
        }
    }

    public function __construct()
    {
        $this->groups = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->name;
    }

    public function wantsEmail(EmailNotification $notification): bool
    {
        return !in_array($notification->value, $this->disabledEmails, true);
    }

    public function wantsPush(PushNotification $notification): bool
    {
        return in_array($notification->value, $this->enabledPush, true);
    }

    /**
     * A member account: a pending registration, or a former member who is a member again.
     */
    public function activate(ActivationMethod $by, DateTimeImmutable $at = new DateTimeImmutable()): void
    {
        $this->enabled = true;
        $this->guest = false;
        $this->membershipEndedAt = null;
        $this->activatedAt = $at;
        $this->activatedBy = $by;
    }

    /**
     * No longer a member (according to the nightly check, or the committee on the user activation
     * page): the account becomes a guest. They can still log in and join events open to guests,
     * and the nightly check makes it a member account again if they rejoin.
     */
    public function endMembership(DateTimeImmutable $at = new DateTimeImmutable()): void
    {
        $this->guest = true;
        $this->membershipEndedAt = $at;
    }

    public function isFormerMember(): bool
    {
        return $this->guest && $this->membershipEndedAt !== null;
    }

    public function isActive(): bool
    {
        return $this->enabled;
    }

    /**
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->username;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        // Stored and group roles stay for when a former member rejoins, but count for nothing meanwhile
        if ($this->guest) {
            return ['ROLE_USER', 'ROLE_GUEST'];
        }
        $roles = $this->roles;
        foreach ($this->groups as $group) {
            $roles = array_merge($roles, $group->roles);
        }
        $roles[] = 'ROLE_USER';
        $roles[] = 'ROLE_MEMBER';

        return array_values(array_unique($roles));
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getRawRoles(): array
    {
        return $this->roles;
    }

    public function setRawRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    /**
     * @return Collection<int, Group>
     */
    public function getGroups(): Collection
    {
        return $this->groups;
    }

    public function addGroup(Group $group): static
    {
        if (!$this->groups->contains($group)) {
            $this->groups->add($group);
        }

        return $this;
    }

    public function removeGroup(Group $group): static
    {
        $this->groups->removeElement($group);

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    /**
     * The session keeps only what Symfony needs to reload the user on the next request: the id,
     * the username to check it is still the same account, and a checksum of the password hash
     * so changing the password logs out other sessions. Anything more goes stale, and breaks
     * old sessions as soon as a property changes type.
     */
    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'password' => $this->password === null ? null : hash('crc32c', $this->password),
        ];
    }

    /**
     * Also reads sessions from before __serialize(), which hold every property under these keys.
     */
    public function __unserialize(array $data): void
    {
        $this->id = $data['id'] ?? null;
        $this->username = $data['username'] ?? null;
        $this->password = $data['password'] ?? null;
        $this->groups = new ArrayCollection();
    }
}
