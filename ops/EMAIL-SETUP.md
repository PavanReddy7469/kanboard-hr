# Email setup

Superbee Aeronautics Pvt Ltd · `inventory.superbeeaeronautics.com/kanboard/`

## How mail actually leaves the building

Two hops, and the split is the whole point:

```
Kanboard (PHP)  --/usr/sbin/sendmail-->  postfix on 127.0.0.1  --SMTP+TLS-->  smtp.gmail.com
     ~0.03s, returns immediately              queues, retries, backs off
```

**Kanboard does not talk to Gmail.** It hands the message to a local
postfix and returns. Postfix delivers in the background.

That is not a refinement, it is the difference between a usable portal and
an unusable one. Kanboard runs jobs synchronously - `QueueManager::push()`
executes inline when no queue driver is installed, and none is - so when
PHP spoke SMTP to Gmail directly, every comment and every task assignment
blocked the browser for the length of a full TCP + STARTTLS + AUTH + send
round trip. Measured on this server: **4.13 seconds per recipient**, and a
comment notifies two people. After the relay: **0.03 seconds**.

Two things come free with it:

- **Retries.** If Gmail is unreachable, postfix queues and backs off.
  Before, the message was logged and lost - there was no retry anywhere.
- **The credential leaves the webroot.** It lives in
  `/etc/postfix/sasl_passwd`, `root:root`, mode `600`. It is no longer in
  `config.php`, which is mode `640` and readable by the `www-data` group,
  and therefore by anything that ever runs as the web server.

---

## 1. The Google App Password

Mail is sent as `info@superbeeaeronautics.com` using a 16-character App
Password, not the Workspace SMTP relay.

That was a deliberate choice. The relay authenticates by **source IP**, and
this instance has no Elastic IP - its public address changes on every
restart. Pinning a relay to it would mean all outgoing mail stopping
silently the next time the box reboots, with no error page and nothing in
Actions to notice. An App Password does not care where it is sent from.

Revisit the relay if an Elastic IP is ever attached; it is the better
long-term answer, it just was not available.

To create or replace the password: sign in to **myaccount.google.com** as
`info@superbeeaeronautics.com` → **Security** → **2-Step Verification**
(must be On) → **App passwords** → name it `Kanboard PMO`. Google shows the
sixteen characters once. Enter it **with the spaces stripped out** - it is
displayed in four groups of four and pasting it verbatim gives you a
19-character password that fails.

`info@` must be a real user account. A group or alias cannot hold an App
Password.

---

## 2. Postfix, as a loopback-only relay

```sh
sudo debconf-set-selections <<< "postfix postfix/mailname string inventory.superbeeaeronautics.com"
sudo debconf-set-selections <<< "postfix postfix/main_mailer_type string 'Satellite system'"
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y postfix libsasl2-modules
```

`libsasl2-modules` is required and easy to miss; without it postfix fails
authentication with the misleading "no mechanism available".

```sh
sudo postconf -e 'myhostname = inventory.superbeeaeronautics.com'
sudo postconf -e 'relayhost = [smtp.gmail.com]:587'
sudo postconf -e 'smtp_sasl_auth_enable = yes'
sudo postconf -e 'smtp_sasl_password_maps = hash:/etc/postfix/sasl_passwd'
sudo postconf -e 'smtp_sasl_security_options = noanonymous'
sudo postconf -e 'smtp_tls_security_level = encrypt'
sudo postconf -e 'smtp_tls_CAfile = /etc/ssl/certs/ca-certificates.crt'
sudo postconf -e 'inet_interfaces = loopback-only'
sudo postconf -e 'inet_protocols = ipv4'
```

Two of those are not optional:

- **`inet_interfaces = loopback-only`** is what stops a mail relay on a
  shared machine being a liability. Postfix listens on `127.0.0.1` only and
  is unreachable from outside. This box also serves
  `tasks.superbeeaeronautics.com`.
- **`inet_protocols = ipv4`** because this host has no working IPv6 route.
  Left on `all`, postfix tries the IPv6 address of smtp.gmail.com first and
  waits for it to fail before falling back - two wasted seconds on every
  single message, visible in the log as
  `Network is unreachable` followed by a successful IPv4 delivery.

The envelope sender has to be rewritten or Gmail sees mail from
`ubuntu@ip-172-31-25-215` and rejects it:

```sh
echo "/.+/    info@superbeeaeronautics.com" | sudo tee /etc/postfix/sender_canonical_maps
sudo postconf -e 'sender_canonical_classes = envelope_sender'
sudo postconf -e 'sender_canonical_maps = regexp:/etc/postfix/sender_canonical_maps'
```

Give root's mail somewhere to go - bounce notices and cron failures land
there, and now that mail queues rather than vanishing, those notices
matter:

```sh
echo "root: psudheep@superbeeaeronautics.com" | sudo tee -a /etc/aliases
sudo newaliases
```

### The credential

```sh
sudo touch /etc/postfix/sasl_passwd
sudo chmod 600 /etc/postfix/sasl_passwd
sudo nano /etc/postfix/sasl_passwd
```

One line:

```
[smtp.gmail.com]:587 info@superbeeaeronautics.com:your16charapppassword
```

```sh
sudo postmap /etc/postfix/sasl_passwd
sudo chmod 600 /etc/postfix/sasl_passwd.db
sudo systemctl restart postfix
```

`chmod` the `.db` too - `postmap` creates it with default permissions and
it contains the same secret.

A quick check that does not print the password: the file should be
**67 bytes** (`[smtp.gmail.com]:587` 20 + space + address 28 + `:` + 16 +
newline). A different length means spaces were left in.

### Prove postfix delivers before involving Kanboard

```sh
sendmail -t <<'EOF'
To: psudheep@superbeeaeronautics.com
From: info@superbeeaeronautics.com
Subject: postfix relay test

If this arrives, the relay works.
EOF

sudo journalctl -u postfix -n 25 --no-pager
```

Wait for `status=sent`. **Do not point Kanboard at a postfix that has not
delivered** - that turns slow mail into no mail.

---

## 3. Kanboard's own configuration

In `config.php` on the server:

```php
define('MAIL_CONFIGURATION', true);
define('MAIL_FROM', 'info@superbeeaeronautics.com');
define('MAIL_BCC', '');
define('MAIL_TRANSPORT', 'sendmail');
define('MAIL_SENDMAIL_COMMAND', '/usr/sbin/sendmail -bs');
define('MAIL_SMTP_USERNAME', '');
define('MAIL_SMTP_PASSWORD', '');
```

`MAIL_SMTP_USERNAME` and `MAIL_SMTP_PASSWORD` must stay **empty**. Postfix
holds the credential now; a copy here would be a second place to rotate and
a readable one.

Verify without printing anything secret:

```sh
php -r 'require "config.php"; printf("transport=%s user=[%s] pass_len=%d\n", MAIL_TRANSPORT, MAIL_SMTP_USERNAME, strlen(MAIL_SMTP_PASSWORD));'
```

Expect `transport=sendmail user=[] pass_len=0`.

`config.php` is gitignored and lives only on the server, so a deploy will
not overwrite it. Always `php -l config.php` after editing: a syntax error
there takes the whole portal down.

### The UI can silently override two of these

**Settings → Email settings** has its own *Email sender address* and *Email
transport* fields. They are stored in the database, and
`MailHelper::getMailSenderAddress()` and `getMailTransport()` both read the
stored value first, falling back to the constants above only when it is
empty.

So anything typed on that page wins over `config.php`, with no hint on
either screen that the other exists. Leave both blank. If mail one day
comes from the wrong address and the file looks right, that page is the
first place to look.

---

## 4. Set the portal address — do not skip this

**Settings → Application → Application URL**

```
https://inventory.superbeeaeronautics.com/kanboard/
```

(with the trailing slash)

This is a **database setting, not a constant in `config.php`.** Until it is
filled in, `url->base()` returns `http://localhost/` and every link in
every email — the task button, the sign-in link in the welcome mail — points
at the recipient's own machine. Core's own templates silently drop their
links when it is empty; this fork's templates say so in the body instead,
so if a test email arrives telling you to set the Application URL, this is
the step that was missed.

While you are on that screen, set **Timezone** to `Asia/Kolkata`. It
starts as `UTC`, which is 5 hours 30 minutes behind you - so "due today"
would be decided against the wrong day for anything due after 18:30 local,
and the 08:30 cron would run at 14:00 IST.

Ignore **"Enable notifications by default for all new users"** on that
page. It does the same job as the plugin, but only for accounts made
through the Users screen; the plugin's `UserModel::create()` override
covers the API, invitations and imports as well. Ticking it additionally
switches on in-app web notifications, which is a preference, not a fix. The
reminders decide "is this due today" in the server's timezone, so a server
left on UTC will tell people a task is due today at 05:30 their time, and
on the wrong day for anything due late in the evening.

---

## 5. Schedule the daily run

The date reminders are a cron job. Without it, nothing dated is ever sent —
task assignment and comment notifications still work, because those are sent
in the request that causes them.

As the user that owns the web root (**not root** — the CLI writes to
`data/cache` and `data/debug.log`, and a root-owned file there makes the
next web request fail):

```sh
crontab -e
```

```cron
30 8 * * *  sh /var/www/kanboard-hr/ops/send-reminders.sh
```

**`sh`, not the path on its own.** The deploy's permissions pass runs
`chmod 640` over every file in the tree, so nothing in `ops/` keeps its
executable bit and calling the script directly fails with `Permission
denied` — silently, because cron mails the error to a local mailbox nobody
reads. The workflow invokes `ops/set-php-limits.sh` the same way, for the
same reason.

`ops/send-reminders.sh` runs Kanboard's own `cronjob` (overdue
notifications, project stats, automatic actions) and then this fork's
`taskmanager:reminders`.

08:30 rather than 09:00 on purpose: almost everything on a shared host is
scheduled on the hour, and mail queued at 09:00 arrives late.

---

## Testing it

**See what would be sent, without sending anything:**

```sh
cd /var/www/kanboard-hr
php ./cli taskmanager:reminders --dry-run
```

Prints a table of every reminder it would send and to whom. Sends nothing
and records nothing, so it is safe to run as often as you like.

**Rehearse a future date:**

```sh
php ./cli taskmanager:reminders --dry-run --date=2026-12-01
```

**Send for real and show what went:**

```sh
php ./cli taskmanager:reminders --show
```

**Test the transport itself** — create a throwaway user with your own
address, which triggers the welcome mail immediately.

---

## What gets sent

| When | To whom | Source |
|---|---|---|
| Account created | the new user | this fork |
| Task assigned to you, commented on, closed, reopened | the people the project notifies | Kanboard |
| Task starts today | the assignee | this fork |
| Task due in 3 days | the assignee | this fork |
| Task due today | the assignee | this fork |
| Task overdue | project members with notifications on | Kanboard |
| Project end date today or in 3 days | that project's managers and team leads | this fork |

A Kanboard **task** has a start date and a due date, and nothing else — the
end date is a property of the **project**. That is why the project row is
the only "end date" line in the table.

To change the three-day warning, edit `REMIND_BEFORE_DAYS` in
`plugins/TaskManager/Model/ReminderModel.php`.

---

## Everyone is opted in

Kanboard defaults `users.notifications_enabled` to `0`, so configuring SMTP
on its own changes nothing — every message is composed, addressed and then
dropped, with no error to explain it.

Schema migration 13 switches everyone on and gives each account an `email`
delivery type. Both halves are needed: with the switch on but no row in
`user_has_notification_types`, the delivery loop runs zero times and the
mail is dropped exactly as before.

Anyone can still turn it off for themselves under **My profile →
Notifications**. Nobody is opted out by the migration.

---

## When it does not work

Run the dry run first — it tells you whether the problem is *selection*
(nothing listed) or *delivery* (listed but nothing arrives).

| Symptom | Cause |
|---|---|
| Dry run lists nothing | No task has a start or due date within the window, or the tasks are unassigned — a task with no assignee is deliberately never mailed about |
| Lists rows, says `no (opted out or no address)` | That person has no email address on their account, or turned notifications off |
| Nothing arrives, no error | Two places to look now, in order: `sudo journalctl -u postfix -n 50` for delivery, then `data/debug.log` for whether Kanboard tried at all |
| `SASL authentication failed` in the postfix log | The App Password is wrong, has spaces in it, or has been revoked. `/etc/postfix/sasl_passwd` should be 67 bytes |
| `no mechanism available` | `libsasl2-modules` is missing or postfix needs restarting after it was installed |
| `Network is unreachable` then a successful delivery | IPv6 being tried first. `sudo postconf -e 'inet_protocols = ipv4'` |
| `status=deferred`, mail sitting in `mailq` | Gmail unreachable. Postfix will retry on its own; `sudo postqueue -f` forces it now |
| Mail is fast but never arrives | Kanboard is handing off fine and postfix is dropping it. The postfix log is the only place this shows |
| Mail arrives, links point at `localhost` | Step 4 was skipped |
| Reminders arrive a day early or late | Server timezone. Set it in Settings → Application |
| Everyone gets two of everything | A second crontab entry. `crontab -l` on every account on the box |

An App Password allows roughly 2,000 messages a day, which this will not
approach.

### Where to look, and in what order

```sh
sudo journalctl -u postfix -n 50 --no-pager   # did it leave the building?
mailq                                          # anything stuck?
sudo postqueue -f                              # retry now
tail -50 /var/www/kanboard-hr/data/debug.log   # did Kanboard even try?
```

A behaviour change worth knowing: a delivery failure used to be a silent
log line and a lost message. It is now a growing queue. That is strictly
better, but it does mean `mailq` is worth a glance occasionally - nothing
alerts on it.
