# Deploying a community

Each community is its own deployment of this app. These notes assume Laravel Cloud.

## Before the first deployment

1. **Attach a MySQL or Postgres database.** Do not deploy on SQLite: Laravel Cloud resets its filesystem on every deployment, and the database file goes with it.
2. **Attach a storage bucket with public visibility** and make it the default disk. Uploaded logos, covers and page images follow `FILESYSTEM_DISK`; set `MEDIA_DISK` only to send them somewhere else. If this bucket is private, images still load, but through signed links that expire after six days, so link previews shared elsewhere lose their pictures.
3. **Attach a second, private storage bucket** and set `RESOURCES_DISK` to its disk name. Do not make this one the default disk: new images would go into it. Files in the resources library go there, because some are for members only. Never point it at the public bucket. Until it is set, the library takes links only. Then upload a large file once: the library allows 50 MB, and the host's own upload limit or the bucket's CORS rules may stop it sooner.
4. **Run a queue worker.** Sign-up verification and "Forgot password" emails are queued and are not sent without one, and neither are event confirmations and reminders.
5. **Turn on the scheduler.** It runs `events:send-reminders` every hour, which emails people in the 24 hours before an event, and helpers a day earlier. Without it nobody is reminded. It also sends news marked **Email this to members**, once, within a minute of being published. Every five minutes, `events:fill-seats` gives free seats to people on the waitlist, for seats added while an event was waiting to be published. If **Event follow-ups** is on, it writes to people the morning after an event.
6. **Set the environment variables** below.

| Variable | Example | What it does |
|---|---|---|
| `APP_NAME` | `River City Woodworkers Guild` | Name shown on the site and in the header, sign-off and footer of every email. Some hosts fill in a run-together default, so set it yourself |
| `APP_URL` | `https://your-domain.org` | Used for the links in emails and calendar files |
| `APP_TIMEZONE` | `America/New_York` | The community's clock, and Eastern if unset. Event times are stored as typed, so set it before adding events. Staff screens always use it; members can pick their own time zone in their profile |
| `COMMUNITY_MEMBERSHIP` | `account` | `account`: every verified account is a member, and plans and memberships are hidden from staff and visitors. `paid`: members need an active membership record |
| `RESOURCES_DISK` | `private` | Private disk for library files. Never the public image bucket |
| `ADMIN_EMAIL` | `you@example.com` | Platform admin created by the first seed |
| `ADMIN_PASSWORD` | leave empty | Leave it empty and the admin gets an email to choose their own. If that email fails, use "Forgot password" |
| `MAIL_MAILER` | `resend` | The default, `log`, sends nothing |
| `RESEND_API_KEY` | | Needed for `resend` |
| `RESEND_REPLY_DOMAIN`, `RESEND_WEBHOOK_SECRET` | `reply.your-domain.org` | Optional. Both set lets people answer conversations by email. See below |
| `MAIL_FROM_NAME` | leave unset | Sender name on emails. Uses `APP_NAME` when unset |
| `MAIL_FROM_ADDRESS` | `hello@your-domain.org` | Must be on a domain verified in Resend |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | | Optional. Both set shows **Continue with Google**. See below |

## Deploy command

```sh
php artisan migrate --force && php artisan db:seed --force
```

Both are safe on every deployment: the seeder adds what is missing and never overwrites accounts or plans. Never use `migrate:fresh` or `migrate:refresh` here, because they delete all data.

## Inviting people

In the Admin panel, **Users > Invite user** creates the account and emails a link to choose a password. The link works for 7 days, and using it verifies the email address. **Resend invitation** is on the users list until they accept. Only the `admin` role can manage users there. Community managers can add members too, if an admin allows it: see [Members](#members-and-safety-class-records).

## Locations and their managers

In the Community panel, **Locations** holds each venue. A public location has its own page at `/locations/...` with its upcoming events. A private one only appears on its events, and only to members and people with a seat. Description, links, phone and email are optional, and each shows publicly only when checked.

Community managers can add people under **Managers** on a location. No role is needed: they get into the Community panel, but find only that location, its events and those events' registrations. They cannot add or delete locations or choose managers.

## The public events page

Visitors can see `/events` as a list, as cards or as a calendar. In the Admin panel, **Settings** picks the one that opens first; it is cards until someone changes it. A link can ask for a view, as in `/events?view=calendar&month=2027-01`.

## Seeing the site as a member

In the Admin panel, open the actions menu on a row in **Users** and choose **Impersonate**. It signs you in as that person until you choose **Return to my account** in the bar at the bottom of the page, or sign out. Only the `admin` role can do this, and never to another admin or a suspended account. Changes you make are saved as theirs. Each start and end is written to the application log with both user ids.

## Ways to sign in

People can use a password, or have a sign-in link emailed to them. The link works once, for 20 minutes.

To add **Continue with Google**, create an OAuth client of type *Web application* in the Google Cloud console, add `https://your-domain.org/sign-in/google/callback` as an authorized redirect URI, and set the two variables above. A Google sign-in opens the existing account with the same address, or creates one. It only trusts addresses Google has verified.

## Turning features on and off

In the Admin panel, **Features** has a switch for each part of the site a community may or may not want. Turning one off hides it and keeps its data. Features that change what members see start off, so a new release does not surprise anyone.

**Create separate finance control panel** decides where membership plans and dues are managed. It starts off, which puts them in the Admin panel. People with the `treasurer` role can then sign in at `/admin`, where they see only plans and memberships, and old `/finance` links lead there. Switch it on to move both to a panel of their own at `/finance`; treasurers then cannot open the Admin panel. Neither shows when `COMMUNITY_MEMBERSHIP` is `account`.

In code, each switch is a case of `App\Enums\Feature`. Ask `Feature::Directory->enabled()`, or put the `feature:directory` middleware on a route.

## What people get emailed

Each person picks, per topic, whether to get an email, in their profile or under **Email choices** in their menu. Everything also shows under the bell on the site. Emails about events someone signed up for always go out.

In code, extend `App\Notifications\CommunityNotification` for anything optional. It applies the person's choice, skips suspended accounts, and adds the unsubscribe link and headers. Add a case to `App\Enums\NotificationTopic` for a new kind of activity.

One news email to everyone counts once per person against your mail plan. Resend's free plan stops at 100 emails a day.

### The weekly summary

With **Weekly summary** switched on, everyone gets one email a week with events in the next two weeks, news that was not emailed, questions without an answer, new posts and new members in the directory. People can also choose to get mentions, conversations and news there instead of right away. Nobody gets one in a quiet week. It goes out at 8 in the morning on the day chosen in the Admin panel under **Settings**, Thursday to begin with, and it counts once per person against your mail plan.

`App\Support\WeeklyDigest` builds it, one method per section.

## News and messages

In the Community panel, **News and messages** holds both. **Send a message** opens the form set to private and emailed now. Each item is either public, which makes it news on the site, or private, for all members or only certain lists: a membership level, a staff role, or people picked by name. Lists can also be left out with **Hide from**. People a private item is not for cannot see that it exists.

A list is worked out when someone reads or the email goes out, so a new community manager also sees older messages to community managers. `App\Support\MemberLists` is where to add another kind of list.

## Conversations

With **Conversations** switched on, members can talk below each event, news item and resource. A conversation has no privacy of its own: whoever can open the page can read and write there, except guests, who are asked to sign in. Private messages to certain people have none, because an answer would show who else got it. Everyone signed up for an event follows its conversation, and so does anyone who writes. Community managers hear about the first comment in each one. They can delete comments and close a conversation; location managers can do that for their events.

Photos are made smaller and lose their location data. They are stored on the `RESOURCES_DISK`, and only comments without photos are possible when that is not set.

**Review first posts** is on by default once conversations are. The first thing a new person writes waits in Community > Review posts, and managers get one email when that list was empty before. People who came to an event, pay dues or were approved before are not held. Members can report a comment, which stays visible until a manager decides. Hidden comments, and everything from a suspended account, are seen only by their author and organizers.

In code, add the `HasConversation` concern to a model, fill in its three methods, and put `<livewire:conversation-thread :subject="$record" />` on its page.

## Welcoming new members

With **Welcome new members** switched on, someone who just joined sees three quick steps on their first visit to their account: a photo, their skills and whether others can find them, then a hello to the other members, then a first event. Each step is saved as they go, and all of it can be skipped. The hello is a post of the kind *I'm new here*, so it needs Show, tell and ask, and an organizer reads it first while **Review first posts** is on.

An hour after someone joins, one volunteer is asked to say hello to them. Volunteers take turns and are chosen in Admin > Settings; without any, community managers do it. Someone who has not signed up for or written anything after a week gets one email with the next three events. Members who joined more than a month before are left alone.

## Show, tell and ask

With **Show, tell and ask** switched on, members get a **Posts** page for what they made or learned and what they are stuck on. Only members see it. The kinds of post are in the Admin panel under **Post types**: rename them, add more, or retire one without losing its posts. A kind that asks for help can be marked as solved, and community managers hear about each new question.

### Asking the people who know

With **Ask the people who know** also switched on, a question can name up to three skills from the member profiles. Up to five members who listed one are invited to answer, those asked longest ago first, and nobody more than once every three days. The person who asked sees how many were asked, never who. After a day without an answer, up to five more are asked and community managers get a reminder. Members can turn this off in their email choices.

### A home page that shows life

With **Living home page** switched on, signed-in members get a home page of their own: the event they are going to next, questions they could answer, recent posts, the latest conversations and news for them. It only shows parts that are switched on and things they may see. Authors can also choose *Show this to everyone* on a post. Visitors then see it with its author's name, on the home page and at its own address, but not what was said about it. Switching this off makes those posts members only again.

## Exchange board

With **Exchange board** switched on, members get a page where they offer and look for tools, material and other things, each with photos. Something stays up for two weeks, a month or three months, or until its author marks it as sold or taken. After that its author can put it up again with one tap. Others answer below it, or write to its author when **Messages between members** is on. New things are in the weekly summary. Only members see the board, and the site has no part in any payment. It needs Show, tell and ask, and the kinds (*For sale*, *Free*, *Wanted*, *To borrow*) are under **Post types** with the other ones.

## Search

With **Search** switched on, there is a search button at the top of every page, on phones in the menu. It looks in events, news, resources, posts, the exchange board, conversations, groups, people and pages, and each visitor finds only what they could open anyway. Private messages are never searched. Someone who writes a question sees similar ones while they type the title, answered ones first. `App\Support\SiteSearch` does it with plain database queries, so there is no search service to run.

## Reactions

With **Reactions** switched on, one tap on a comment or a post says *Nice work* or *Helpful*, and *I'd come to this* on a post shows which topics could fill an evening. Members see who tapped. Nobody is emailed about it.

## Polls

With **Polls** switched on, a news item, a private message, an event or a member's post can ask one question with two to ten answers. Members see the results after they answered; organizers can always look. A poll can leave names out, which cannot be undone once people answered, and a message for certain people never shows names. When the news item is emailed, each answer is a link that opens the page with that answer filled in, and one tap sends it. Opening the link alone does not vote, because mail scanners open links too.

In code, add the `HasPoll` concern to a model that has a conversation, `PollFields::section()` to its form, and `<livewire:poll-box :subject="$record" />` to its page.

## Help at events

With **Help at events** switched on, an event in the Community panel gets a **Help wanted** tab. List what you need there, such as *Five-minute skill presenter*, *Bring a jig* or *Set-up crew* for three people. Members take something on from the event page. They get a confirmation with a calendar file, a reminder two days before, and an email when the event moves or is cancelled. When somebody drops out, the organizers hear and the job is open again. You can also put a member down yourself. Open jobs show on the member home page and in the weekly summary. Duplicating an event copies its jobs, not the people.

Helping does not take a seat: someone who also comes to the event still registers.

## Groups

With **Groups** switched on, community managers start a project team or an interest group under Programs > Groups, and choose who leads it. A group has its own people, conversation, files and upcoming events. Start with one: too many groups make every one of them look empty.

- **Open:** every member can read along. People join with one tap, and only then write.
- **Private:** members see the name and description in the list and ask to join. A leader lets them in on the group's page. Only the people in it and community managers read what is there, and its files show nowhere else.

An event can belong to a group, which puts it on the group's page. It does not change who can see the event, so use **Members only** for that. A message under News and messages can go to a group.

Files that trusted people share in a private group need no review. Deleting a private group sends its files back to **waiting for review** instead of showing them to everyone.

## Messages between members

With **Messages between members** switched on, members can write to anyone in the directory who has not turned it off in their profile. The message arrives by email and can be answered by email (see below), and neither sees the other's address. Only the two of them can read it. Organizers cannot, and neither can an admin who uses the site as one of them. When someone reports a message, organizers see the text of that one message in Community > Review posts and can hide it. Members can block each other. Someone new can write to two new people a day, everyone else to ten.

Messages are under **Messages** in My account, with the number of unread ones beside it. Opening a conversation or answering it, by email too, marks it as read. Links to `/messages` in emails and on the public site lead there.

## Answering by email

People can answer a conversation by replying to its email. To set it up:

1. In Resend, add a domain that is only for replies, such as `reply.your-domain.org`, turn on receiving, and add the MX record it shows to your DNS. Use a subdomain: an MX record on your main domain would redirect all of its mail.
2. In Resend, add a webhook to `https://your-domain.org/webhooks/resend` for the event `email.received`.
3. Set `RESEND_REPLY_DOMAIN` to that domain and `RESEND_WEBHOOK_SECRET` to the webhook's signing secret. `RESEND_API_KEY` must be allowed to read received emails, so a key for sending only is not enough.

Each email then has a private reply address for that person and conversation. A reply is posted only when it comes from the address on their account. Quoted text and signatures are left out, and photos are added. Someone whose reply cannot be posted is told why. Changing `APP_KEY` stops the reply addresses in emails already sent.

## The app and phone notifications

With **App and phone notifications** switched on, members can put the site on their home screen (their browser offers it, or on an iPhone **Share > Add to Home Screen**) and switch on notifications for that phone or computer on the page behind the bell. They then get one for everything they are emailed about right away, and for changed and cancelled events and reminders. In their choices they can also pick **Only a notification on my phone** for a topic.

- Nothing to set up and nothing to pay. The keys are made the first time and kept encrypted with the app key. If you ever replace the app key, people have to switch it on again.
- It needs HTTPS and outgoing access to Google, Apple, Mozilla and Microsoft, whose browsers deliver it. The text is encrypted, so they cannot read it.
- On an iPhone it only works from the home screen. The app there has its own sign-in, and a sign-in link from an email opens in Safari instead, so people sign in there with their password or Google.
- Signing out stops notifications on that device.

## Changing or cancelling an event

Changing the time or place of a published event emails everyone signed up, with a new calendar file. The email waits five minutes, so several saves in a row send one. Adding seats moves people up from the waitlist. **Cancel event** on the edit page tells everyone and keeps the page up; deleting an event tells nobody.

## Members and safety class records

In the member panel, **Members** shows a card for each person who chose to be listed: photo, name, town and the start of their bio. The card opens their profile with the full bio, their skills and other terms, and a gallery. A term there finds everyone else who has it. With **Show, tell and ask** on, the profile also has their recent posts, the photos in them and the questions they solved; with **Who is going** on, the events they are going to.

Members add up to 12 gallery photos in their own profile. The first is the cover of their card. The photos are kept like the ones in conversations, so the field only shows when `RESOURCES_DISK` is set.

In code, link a name with `$person->profileUrl($viewer)`. It is null when that person is not listed or the viewer may not look.

In the Community panel, **Members** lists every current member as cards or as a list, with their email address. People who are not in the member directory are marked, because other members cannot see them.

A community manager can also add and suspend members once an admin allows it: in the Admin panel, edit the person in **Users** and check **Add and suspend members** below their role. It is off until then; admins always can. They then get:

- **Add member**, which emails an invitation. It creates an ordinary account, never a staff one.
- **Suspend** and **Restore** in the menu on each person and on their page, for as long as needed. They cannot do this to anyone with a staff role, or to themselves.
- The **Not members** list, with people who have not accepted their invitation or have no current dues, and the **Suspended** list.

Safety class and other credential records are not in the menu. Open them from **View records** beside **Requires safety class** when you edit an event, or at `/community/credentials`.

## Site menu

In the Community panel, **Site menu** arranges the links across the top of the public site, for admins and community managers. A link goes to a page, a built-in section, the events in one category, or any web address, and can have a dropdown of its own.

Until someone saves a menu there, the site shows Events, News, Resources and, for members, Posts (the **Show, tell and ask** feature), then the pages with **Show in the site menu** on. After that, new pages are added under **Site menu**, and so is Posts if you switch that feature on later. **Use the default menu** goes back.

## Skills, event categories and other taxonomies

A taxonomy is a list the community sorts its members or events by. A new site starts with **Skills** and **Event categories**; both can be changed or deleted.

- In the Admin panel, **Taxonomies** creates them and sets how each one behaves: members or events, one term or several, required or not, whether to offer it as a filter, whether that filter hides empty items, and whether members can add missing terms. Only the `admin` role gets here.
- In the Community panel, each taxonomy has its own menu entry, where admins and community managers add, rename, reorder, merge and delete the terms.

**Hide empty items** is off by default. When on, each filter offers only the terms that would find something on that page: published upcoming events on the public events page (in its calendar view, events in the month shown), listed members in the directory, and so on. Forms and the terms page always show every term.

A taxonomy's slug is its filter in links, as in `/events?category=class`, so it cannot be changed after creation. Renaming a term keeps its links working.

In code, use the `HasTerms` concern, `TaxonomyFields` for forms and `TaxonomyTable` for tables. `App\Enums\TaxonomySubject` explains how to support another model.

## What needs you

The Community panel's dashboard starts with a short list for community managers: questions without a reply after a day, members who joined up to a month ago and heard from nobody, events and jobs in the next two weeks that need people, regulars who have gone quiet, and whose answers others found helpful. A part shows only when there is something in it and its feature is on.

*Regulars* came to three events or more in a year and then did not come, sign up or write for three months. That needs somebody to mark who came to events, on each event's Registrations tab. While nobody does, the part stays away. What is in private messages is never used, only whether a new member got one.

It is on by default, because members do not see it. Switch it off under **Admin > Features > What needs you**.

## Community activity

The Community panel's dashboard lists what has been happening: events and announcements published or scheduled, registrations, waitlist moves, cancellations, resources and new members. It is for staff only, because it names members and members-only content. It records from the first deployment that includes it.

To add what happened before that, run this once. It reads the real records, dates each story as closely as they allow, and skips anything already in the feed, so running it again does no harm:

```bash
php artisan community:backfill-activity
```

Past stories say less than live ones, because records keep only their latest state. They never name the staff member who acted, a cancelled registration shows only the cancellation, and someone who came off the waitlist shows as registered. Where the exact moment was never stored, the date is the nearest one kept: a cancellation uses the registration's last change, and anything scheduled or first answered "maybe" uses the day it was created.

Members can have a feed of their own on the member dashboard. It starts off; switch on **Activity on the member dashboard** under Features. `App\Support\MemberFeed` decides what each person sees: only what is open to them elsewhere on the site, naming only people listed in the directory. A new story stays out of it until its verb is added there.

Scheduled events and news get their "was published" story from `community:announce-scheduled`, which the scheduler runs every minute.

It is built with [Storyfeed](https://docs.storyfeed.dev). To add a story, dispatch an event from `app/Events` that implements `PublishesToFeed`, and word it in `routes/feed.php`. `php artisan storyfeed:doctor` reports stories without wording. Storyfeed is pre-1.0, so both packages are pinned to a minor version; read their changelogs before raising it.

## Settings in code

Community settings live in `config/community.php`. Read them with `config()`, never `env()`: once the config is cached, `env()` returns nothing.

Ask `User::isMember()` whether someone is a member, and `MembershipMode::chargesDues()` whether to show anything about plans or payment.
