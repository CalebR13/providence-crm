# Email broadcasts

Broadcasts send an HTML email to a list of people captured from a Bridge list
(People, Recruiting, Academic, Ministry or Guest Speakers). A shared template
supplies the design, and each broadcast writes its own message into it. Mail goes
through Postmark's **broadcast** message stream, never the transactional stream
used for invitations.

Code: `app/Services/EmailBroadcasts/`, `app/Jobs/DispatchEmailBroadcast.php`,
`app/Jobs/SendEmailBroadcastChunk.php`, `app/Mail/EmailBroadcastMail.php`, the
`EmailBroadcast*`/`EmailTemplate*`/`EmailUnsubscribe*` controllers, and
`resources/views/broadcasts/`. Models are named `EmailBroadcast*` to avoid
Laravel's event-broadcasting `Broadcast` facade.

## Who can use it

| Permission | Grants |
|---|---|
| `broadcasts.send` | Manage the shared template library; capture audiences from lists the user can see; compose, test, send, cancel and retry their own broadcasts |
| `broadcasts.view_all` | See every user's broadcasts and recipients |

The **Email Broadcaster** role holds `broadcasts.send`. System administrators
have both. Grant the role (or the permission directly) in Settings → Users.

## Sending a broadcast

1. **Template.** Broadcasts → Templates → New template. Paste or upload a complete
   HTML email. The page has an LLM brief to paste into Claude or ChatGPT with the
   design request. Bridge removes scripts, forms, iframes, external stylesheets
   and event handlers, inlines the CSS, and reports unknown merge tags as errors.
   Put `{{ content }}` once, on its own inside a table cell, where each
   broadcast's message goes (the **message area**). A template without it is
   sent exactly as designed.
2. **Audience.** On a list page, filter or select people, then choose
   **Actions → Send email**. The selected people are captured into a new draft;
   later changes to the list do not change the draft.
3. **Compose.** Pick the template, set the subject and preview text, and write
   the message (see below). The audience card shows who will receive it and who
   is skipped and why. Preview the email as any of the first eligible recipients.
4. **Test.** Send a test to your own account address. A test is required for the
   current content; changing the template, subject, preview text or message
   requires a new test.
5. **Send.** Review the counts and confirm. Sending runs on the queue in chunks
   of 100 and the broadcast page updates as it goes. It can be cancelled while
   recipients are still pending.

### The message

The compose page has a formatting editor for the message: headings 1–3, bold,
italic, strikethrough, bulleted and numbered lists, links and pictures, plus a
**Merge tag** menu that inserts tags at the cursor. It is stored as Markdown on
the broadcast (`body_markdown`) and rendered by `BroadcastBodyRenderer`:

- Raw HTML typed into the message is shown as text, and unsafe links
  (`javascript:` and similar) are dropped.
- Every element gets inline styles. Font family, colour, size and line height
  are copied from the elements around `{{ content }}`, so the message matches
  the template.
- A template with a message area needs a message, and a message can't be sent
  with a template that has no message area. Pictures must use `https://` URLs.

### Pictures in the message

The picture button uploads to `POST /broadcasts/{broadcast}/images` (drafts
only). `BroadcastImageStore` accepts JPEG, PNG, GIF and WebP up to 15 MB. It
re-encodes JPEG, PNG and WebP to remove photo metadata such as GPS location,
applies the camera's rotation and caps the width at 1200 px. GIFs are stored
as uploaded so animation survives. The file name carries the size
(`…-1200x800.jpg`), which gives Outlook a `width` of at most 560 px.

Emails link to the pictures, so they must stay online as long as anyone might
open an old email. **Bridge never deletes them.** The production upload key
has no delete right, but through B2's S3 API a delete *hides* the file (its
URL returns 404) instead of removing it. The bucket has no lifecycle rules,
so every version is kept: an admin key can restore a hidden picture by
deleting its hide marker (`b2_delete_file_version` on the `hide` version).
Tested 2026-11-11 on a `qa-checks/` file.

| Environment | Disk | Where |
|---|---|---|
| Production | `broadcast_images` | Public Backblaze B2 bucket `nbbc-bridge-email-images` (created 2026-11-11) |
| DDEV, staging | `public` (default) | `storage/app/public/broadcasts`, served from `/storage` (run `artisan storage:link`) |

Staging can use the B2 bucket too, with `EMAIL_BROADCAST_IMAGE_DIRECTORY=staging/broadcasts`
so its uploads stay apart from production's.

### Merge tags

`{{ first_name }}`, `{{ last_name }}`, `{{ full_name }}`, `{{ email }}`,
`{{ home_church }}`, `{{ recruiter_name }}`, `{{ recruiter_email }}`,
`{{ sender_name }}`, `{{ sender_email }}`, `{{ postal_address }}`,
`{{ unsubscribe_url }}`. They work in the subject, preview text, message and
template. `{{ content }}` is the template's message area, not a merge tag. A
fallback is written
`{{ first_name | default: "friend" }}`. Values are HTML-escaped. Templates are
never compiled as Blade.

If a template has no `{{ unsubscribe_url }}` or `{{ postal_address }}`, Bridge
appends a small footer with the missing piece. The postal address comes from
Settings → General and must be set before anything can be sent.

### Who is skipped

Skips are decided when the broadcast is queued, using each person's current
email:

| Reason | Rule |
|---|---|
| No email address | Blank email, or the person was deleted |
| Invalid or placeholder email | Fails validation, or is in Settings → General's blocked email values |
| Unsubscribed from email | `Person::isUnsubscribedFrom('email')` |
| Unclear unsubscribe flag | A stored unsubscribe value Bridge doesn't recognize; fix the person's flags to include or exclude them |
| Duplicate email address | Another recipient already has the address (lowest person ID wins), so shared household addresses get one copy |
| Suppressed by Postmark | Postmark rejected the address (error 406) after a hard bounce or spam complaint |
| Broadcast cancelled | Still pending when the broadcast was cancelled |

### Sender

The From name and address are the sender's own profile values when the address
domain is in `EMAIL_BROADCAST_SENDER_DOMAINS` (default: the domain of
`MAIL_FROM_ADDRESS`). Otherwise the app From address is used with the sender's
name, and replies go to the sender. Replies always go to the sender.

## Unsubscribing

Every email carries a per-recipient link to `/email/unsubscribe/{token}` and the
`List-Unsubscribe` / `List-Unsubscribe-Post: List-Unsubscribe=One-Click`
headers. Opening the link shows a confirmation page; only the POST (the button,
or a mail client's one-click request) unsubscribes. Unsubscribing adds the
`email` flag to **every** person with that address and records a history entry
on each. Staff can remove the flag on the person's profile.

## Sending safety

- Recipients are captured once, finalized when queued, and each is claimed with
  an atomic `pending → sending` update before its email is sent, so a repeated
  or retried job never sends the same person twice.
- A failed send is marked failed and never retried automatically. **Retry
  failed** on the broadcast page requeues only failed recipients.
- A recipient left in `sending` for more than 15 minutes (for example, the worker
  died mid-send) is shown as unknown: it may or may not have been delivered.
- What was sent is snapshotted on the broadcast, so later template edits don't
  change the history.

## Configuration

| Variable | Default | Purpose |
|---|---|---|
| `POSTMARK_BROADCAST_STREAM` | `broadcast` | Postmark message stream for the `postmark_broadcast` mailer |
| `EMAIL_BROADCAST_MAILER` | `postmark_broadcast` in production, the default mailer elsewhere | Mailer used for broadcasts and tests |
| `EMAIL_BROADCAST_SENDER_DOMAINS` | Domain of `MAIL_FROM_ADDRESS` | Comma-separated domains verified in Postmark |
| `EMAIL_BROADCAST_QUEUE` | `default` | Queue for send jobs |
| `EMAIL_BROADCAST_MAX_RECIPIENTS` | `10000` | Largest audience one broadcast may capture |
| `EMAIL_BROADCAST_IMAGE_DISK` | `broadcast_images` in production, `public` elsewhere | Disk for message pictures. Production never falls back to the app server's disk |
| `EMAIL_BROADCAST_IMAGE_DIRECTORY` | `broadcasts` | Folder for message pictures on that disk |
| `BROADCAST_IMAGES_B2_KEY_ID`, `BROADCAST_IMAGES_B2_APPLICATION_KEY` | — | B2 application key `bridge-email-images` (that bucket only; list, read and write, no delete). Stored in `org-infrastructure` `secrets/b2.sops.yaml` as `b2.bridge_email_images` |
| `BROADCAST_IMAGES_URL` | `https://f001.backblazeb2.com/file/nbbc-bridge-email-images` | Public base URL in emails. Can point to a custom domain in front of the bucket |
| `BROADCAST_IMAGES_B2_BUCKET`, `_REGION`, `_ENDPOINT` | `nbbc-bridge-email-images`, `us-west-001`, `https://s3.us-west-001.backblazeb2.com` | Bucket and S3 endpoint |

On DDEV and staging, broadcasts go to Mailpit through the default mailer.

## Postmark setup (production)

Bridge production sends through the Postmark server **"nwbbc.com server"**
(server ID 5317262). Its **Broadcast** message stream has the stream ID
`broadcast`, which the `postmark_broadcast` mailer uses by default. It was
created on 2026-11-11; before that the server had only transactional streams.

Checked on 2026-11-11:

| Item | State |
|---|---|
| Open and link tracking | Off (server settings) |
| `nwbbc.com` | DKIM and Return-Path verified in Postmark; DMARC `p=none` |
| `pbcmaverick.com` | DKIM and Return-Path verified in Postmark; DMARC `p=none` |

A user's own From address is used only when its domain is in
`EMAIL_BROADCAST_SENDER_DOMAINS`. Staff addresses on both domains need
`EMAIL_BROADCAST_SENDER_DOMAINS=nwbbc.com,pbcmaverick.com`.

### Unsubscribe handling

Postmark requires unsubscribe management on Broadcast streams. Its default,
**Postmark-managed** handling:

- adds Postmark's own unsubscribe link to the bottom of each email, in
  addition to Bridge's link;
- replaces Bridge's `List-Unsubscribe` headers with its own, so a mail
  client's one-click unsubscribe goes to Postmark rather than Bridge.

Both links work. Bridge's link flags the person in Bridge. Postmark's link and
one-click unsubscribes suppress the address in Postmark, and Bridge records
that person as "Suppressed by Postmark" the next time a broadcast is sent to
them.

To make Bridge the only unsubscribe path, ask Postmark support to enable
**Custom** unsubscribe handling, explaining how Bridge manages unsubscribes:
per-recipient links, RFC 8058 one-click headers, and suppression before every
send. Then set the stream to Custom, for example:

```bash
curl -X PATCH https://api.postmarkapp.com/message-streams/broadcast \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "X-Postmark-Server-Token: <nwbbc.com server token>" \
  -d '{"SubscriptionManagementConfiguration": {"UnsubscribeHandlingType": "Custom"}}'
```

Postmark suppresses hard bounces and spam complaints on the stream by itself;
Bridge records them as "Suppressed by Postmark" when a send is rejected.
Delivery, bounce and complaint webhooks are not wired yet.

## Staging rehearsal (2026-11-11)

Staging ran a full broadcast through its real queue worker into Mailpit:
the test send, two sent, one duplicate address and one unsubscribed person
skipped, then the one-click unsubscribe over HTTPS. The "Staging QA rehearsal"
broadcast, its template and four `StagingBroadcastQA` test people remain on
staging until the next refresh.

## Not built yet

Postmark webhooks and delivery/bounce stats, sending a template to one person
from their profile, broadcasts on the person timeline, Campaign Members as an
audience, scheduling and cadences.
