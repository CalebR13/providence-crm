# Email broadcasts

Broadcasts send one designed HTML email to a list of people captured from a
Bridge list (People, Recruiting, Academic, Ministry or Guest Speakers). Mail goes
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
2. **Audience.** On a list page, filter or select people, then choose
   **Actions → Send email**. The selected people are captured into a new draft;
   later changes to the list do not change the draft.
3. **Compose.** Pick the template and set the subject and preview text. The
   audience card shows who will receive it and who is skipped and why. Preview
   the email as any of the first eligible recipients.
4. **Test.** Send a test to your own account address. A test is required for the
   current content; changing the template, subject or preview text requires a new
   test.
5. **Send.** Review the counts and confirm. Sending runs on the queue in chunks
   of 100 and the broadcast page updates as it goes. It can be cancelled while
   recipients are still pending.

### Merge tags

`{{ first_name }}`, `{{ last_name }}`, `{{ full_name }}`, `{{ email }}`,
`{{ home_church }}`, `{{ recruiter_name }}`, `{{ recruiter_email }}`,
`{{ sender_name }}`, `{{ sender_email }}`, `{{ postal_address }}`,
`{{ unsubscribe_url }}`. A fallback is written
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
audience, Markdown-written emails, scheduling and cadences.
