# Durf member portal

The member portal of Buitensport Vereniging Durf, running at <https://portal.buitensportdurf.nl>.
Members sign up for events, organisers plan them, and everyone gets them in their own calendar.

## Features

- **Events**: description in Markdown, image, location, member and guest price, subscriber limit, opening date and
  deadline for subscribing, and questions for subscribers to answer. Shown as cards or as a list.
- **Readable links**: `/event/weekend-ardennen` for an event, `/event/training` for a series (leads to the next
  occurrence) and `/event/training/2026-12-01` for one occurrence. Changed links keep redirecting.
- **Recurring events**: a series rule creates the occurrences ahead of time (nightly cron). A single
  occurrence can be changed, rescheduled or cancelled without the series overwriting it.
- **Subscriptions**: members subscribe, bring guests, and edit or cancel their subscription. Guests
  without an account can subscribe to events that allow it.
- **Calendar feeds** (iCal): all events, per tag, and a personal feed with your own events and who
  else is coming.
- **Email**: subscription confirmations, reminders, and notices when an event changes or is cancelled. Members choose
  which ones they get.
- **App**: installable on phones (Android and iOS) as a web app, with an offline page. Push notifications for
  reminders and changes are off until a member turns them on; the installed app asks once.
- **Accounts**: registration with email verification, password reset, and groups with roles. Members stay logged in
  for a year per device, and can see and log out their devices.
- **Member check** (Conscribo): a member's new account is active as soon as they confirm their email address, and a
  nightly job makes accounts guests when the membership ends. See [Member check](#member-check-conscribo).
- **Admin** (EasyAdmin) for users, groups, tags, events and subscriptions.
- **Languages**: Dutch (default) and English, picked from the browser and remembered per user.

## Tech stack

- PHP 8.4+ and Symfony 8.2
- Doctrine ORM on MariaDB 11.8 (MySQL works too)
- Twig with Bootstrap 5 and Bootstrap Icons, served through AssetMapper (no Node or build step)
- EasyAdmin, eluceo/ical, rlanvin/php-rrule, VichUploader with Flysystem, minishlink/web-push
- Sentry SDK, reporting to a self-hosted Bugsink
- Deployer for deployments

## Getting started

### Requirements

- PHP 8.4 or newer, with the `intl`, `ctype`, `iconv` and `pdo_mysql` extensions
- MariaDB or MySQL
- [Composer](https://getcomposer.org/download/)
- A web server: the [Symfony CLI](https://symfony.com/download) is the easiest, but nginx or Caddy with
  php-fpm work just as well

On macOS:

```bash
brew install php mariadb composer symfony-cli/tap/symfony-cli
brew services start mariadb
sudo mariadb-secure-installation
```

### Setup

```bash
git clone git@github.com:buitensportdurf/portal.git
cd portal
composer install
```

Create a database and a user for it:

```sql
CREATE DATABASE `durfportal` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'durfportal'@'localhost' IDENTIFIED BY 'a-password';
GRANT ALL PRIVILEGES ON `durfportal`.* TO 'durfportal'@'localhost';
```

Create a `.env.local` with at least the database connection (see [Configuration](#configuration) for
the rest). It is not committed, so local settings and secrets stay out of git:

```dotenv
DATABASE_URL="mysql://durfportal:a-password@127.0.0.1:3306/durfportal?serverVersion=11.8.6-MariaDB&charset=utf8mb4"
```

Create the tables and some test data:

```bash
bin/console doctrine:migrations:migrate
bin/console app:seed:test-scenarios
```

The seed command creates the accounts `testadmin` (admin) and `testmember`, both with password
`test`, plus a handful of events to try things out on.

Start the server and open the URL it prints:

```bash
symfony server:start
```

## Configuration

Set these in `.env.local` (locally) or in `shared/.env.local` on the server. The defaults live in
`.env`.

| Variable                  | What it does                                                                   |
|---------------------------|--------------------------------------------------------------------------------|
| `DATABASE_URL`            | Database connection                                                            |
| `APP_SECRET`              | Signs sessions and links, and hashes the anonymous addresses in calendar feeds |
| `URI_BASE`                | Base URL for absolute links in emails and calendar feeds                       |
| `MAILER_DSN`              | How mail is sent; `null://null` drops all mail                                 |
| `MAILER_FROM`             | Sender address of all mail                                                     |
| `COMMISSION_EMAIL`        | Gets a mail for every new account; empty to switch off                         |
| `EVENT_REMINDERS_ENABLED` | `1` to send event reminders (the cron job does nothing while this is `0`)      |
| `VAPID_PUBLIC_KEY`        | Push notifications; make the pair with `app:push:vapid-keys`. Empty: no push   |
| `VAPID_PRIVATE_KEY`       | The secret half of that pair                                                   |
| `SENTRY_DSN`              | Where errors are reported; leave it out locally                                |
| `CONSCRIBO_ACCOUNT`       | Conscribo administration to check members against. Empty: no member check      |
| `CONSCRIBO_USERNAME`      | Conscribo user with read rights on relations only                              |
| `CONSCRIBO_PASSWORD`      | Its password                                                                   |
| `CONSCRIBO_MEMBER_GROUP`  | Relation group that holds the members (`Leden`)                               |
| `CONSCRIBO_MEMBER_START_FIELD` / `_END_FIELD` | Relation fields with the membership dates (`datum_lid`, none). Optional |
| `CONSCRIBO_SWITCH_OFF`    | `1` to make accounts guests when the membership ended; `0` (default) only lists them |

### Member check (Conscribo)

Durf's member administration is in [Conscribo](https://www.conscribo.nl/APIDocs). With the variables above set:

- **Registration**: the signup email holds a link that confirms the address (anyone can register with someone else's,
  so nothing is looked up before). Is the address a member's, the account is active at once and the committee gets a
  note; otherwise it waits for the committee as before. A guest turning into a member is checked right away.
- **Nightly** (`app:members:sync`, 04:30): confirmed registrations of members are activated. With
  `CONSCRIBO_SWITCH_OFF=1`, an account whose membership ended, or whose address is not in Conscribo, also becomes
  a guest account and is logged out everywhere; it becomes a member account again when the person rejoins. The committee gets a summary when
  something changed. Try it with `--dry-run`.
- **User activation page**: lists the active accounts that are not a member according to Conscribo, with what
  Conscribo has on them, and a button to make one a guest by hand (no email). Doing it nightly stays off until that
  list looks right.
- **Former members** keep their account, password and history, but as a guest: they can log in and join events open
  to guests, and their own and their groups' roles count for nothing. Logging in tells them why. Registering again with
  the same address turns it back into a pending registration.
- A member is someone in the group *Leden* whose start date is not in the future (and whose end date, if there is a
  field for it, has not passed). Durf's administration has no end date, so take people who leave out of *Leden*;
  *Uit te schrijven leden* changes nothing by itself.
  With `CONSCRIBO_MEMBER_GROUP` and `_START_FIELD` both empty, everyone in Conscribo counts as a member; archived former
  members are not in it. That needs no relation numbers, but links no accounts to them either. One member among people sharing an address is enough.
- **Relation number**: an account is linked to a person in Conscribo by their relation number (*Relatienummer*). It
  is filled in automatically when the address matches exactly one person (not for an address a family shares), and
  an admin can enter it for someone whose address differs. A linked account is checked by number, not by address.
- Each account records when and how it was last activated: by the committee (the activation page or the admin), at
  registration through Conscribo, or by the nightly check. Accounts from before this have it empty.
- For an account whose address is not in Conscribo, the page suggests people with a similar name (only the name)
  (`CONSCRIBO_NAME_FIELD`): accents, word order and particles are ignored, and a small typo or an initial is allowed.
  A suggestion only: change the address or enter the relation number yourself. People whose address another account
  uses are left out.
- The page also shows the day an account was last used (since December 2026; only the day is kept, and an admin
  impersonating someone does not count).
- Left alone: guests, accounts marked *Exempt from membership check* in the admin, and people who manage accounts
  (only reported). Nothing changes when Conscribo fails or lists no members, or when more than 10% (at least 5)
  would be made guests at once; `--force` overrides that last one.
- **Conscribo user**: make a user group with *Limiteren per relatietype*, only *Lezen* on *Personen*, no financial
  rights, and a user that is only in that group (not in Beheerders). It must be able to see the fields
  *Relatienummer*, *E-mailadres* and *Datum inschrijving*, and the relation groups; nothing else. Conscribo masks a
  hidden field as "Vertrouwelijk" instead of reporting an error; the group check refuses masked relation numbers. Conscribo has no test server; develop against a demo account (three weeks) from their site.

## Development

```bash
bin/phpunit                           # run the tests (no database needed)
bin/console app:test:mail <username>  # send a test mail to a user
bin/console app:push:test <username>  # send a test push notification to a user's devices
bin/console importmap:require <pkg>   # add a JS/CSS package, then `composer pin-assets`
bin/console ux:icons:import bi:<name> # store a Bootstrap icon in assets/icons
bin/console doctrine:migrations:diff  # create a migration after changing an entity
```

Scheduled jobs (on the server, from cron):

```bash
bin/console app:recurring-events:generate  # create upcoming occurrences, nightly
bin/console app:events:send-reminders      # mail subscribers of events starting soon, daily
```

### Project layout

| Path                      | Contents                                                     |
|---------------------------|--------------------------------------------------------------|
| `src/Controller`          | Pages; `Admin/` holds the EasyAdmin CRUD controllers         |
| `src/Entity`              | Doctrine entities; events, subscriptions and tags in `Event/` |
| `src/Recurrence`          | Recurring events: series rules, planning and syncing         |
| `src/Security`            | Logged-in devices (remember-me tokens); `Voter/`: who may see, edit and subscribe to what |
| `src/Push`                | Sending push notifications                                   |
| `assets`                  | CSS, JS, icons and images, served through AssetMapper        |
| `src/Slug`                | Event links: generating, checking and resolving slugs        |
| `src/Service`             | Calendar building, email, and the other shared bits          |
| `templates`               | Twig templates; mails in `email/`                            |
| `translations`            | ICU message files for English and Dutch                      |
| `migrations`              | Database migrations                                          |
| `tests`                   | PHPUnit tests                                                |

### Translations

All texts are written in English in the code and templates, and translated in
`translations/messages+intl-icu.{en,nl}.yaml`. A test fails when a text is missing from one of the
languages, so add new texts to both files.

### Roles

Roles are given to users directly or through groups. `ROLE_USER`, `ROLE_GUEST` and `ROLE_MEMBER` follow from the
account itself; a guest gets none of the others, even when stored on the account or its groups.

| Role                    | May                                                     |
|-------------------------|---------------------------------------------------------|
| `ROLE_USER`             | Every logged-in account, guests included                |
| `ROLE_GUEST`            | Guests (former members too): only events open to guests |
| `ROLE_MEMBER`           | Every member account: all events, profile               |
| `ROLE_EVENT_EDIT`       | Create and edit events                                  |
| `ROLE_EVENT_RECURRING`  | Manage recurring events                                 |
| `ROLE_EVENT_ADMIN`      | Both of the above                                       |
| `ROLE_ADMIN_USER`       | Manage users                                            |
| `ROLE_ADMIN`            | Everything above, plus the admin panel                  |
| `ROLE_SUPER_ADMIN`      | Everything, plus switching to another user              |

## Deployment

Production is deployed with [Deployer](https://deployer.org) from your own machine:

```bash
dep deploy -n
```

This deploys the `master` branch from GitHub, so push first. It installs the dependencies, downloads
the importmap packages and checks them against `assets/vendor.sha256`, compiles the assets, runs the
migrations, gives events without a link one (`app:events:assign-slugs`), switches to the new release
and updates the cron jobs. `var/log`, `var/sessions`,
`public/uploads`, `var/storage/photos` (profile photos, kept out of `public/` because they are personal data) and `.env.local` are kept between releases.
