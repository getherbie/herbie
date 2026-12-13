# Herbie Contact Plugin

Internal documentation for developers and LLMs. User documentation:
[README.md](README.md) (installation, configuration, spam protection). Code
and tests are the source of truth.

## Architecture

- One class, `ContactPlugin` (final), implements everything: form rendering,
  submission handling, CSRF/ALTCHA/honeypot/timing/rate-limit checks and mail
  sending. Dependencies are constructor-injected (Config, page repository,
  request, response factory, translator, TwigRenderer, UrlManager, logger,
  Herbie `Cache`).
- Registration via `#[Plugin('contact', requires: [phpmailer ^7.0,
  altcha-org/altcha ^2.4])]`, three Twig functions and one event listener:
  - `contact_form()` → `contactForm()` (current)
  - `contact()` → deprecated alias since 3.3.0 (remove in 4.0)
  - `csrf_token()` → deprecated since 3.3.0 (token now passed to the template
    as `csrf_token` variable)
  - `ResponseGeneratedEvent` → appends the CSRF `Set-Cookie` header
- Files: `ContactPlugin.php`, `config.php` (defaults), `templates/form.twig`,
  `assets/altcha.min.js` (local widget, no external requests),
  `messages/{de,en}.php` (category `contact`).

## Request flow

`contactForm()` runs on every render of the form:

1. `assertContactPageNotCached()` throws if the current page has
   `cached: true` (tokens must be fresh per render).
2. On POST with `button=submit`, checks run in this order, each failure
   redirecting to `?status=failed` (honeypot/timing redirect to
   `?status=successful` without sending mail — silent for bots):
   rate limit → CSRF → ALTCHA → `filterFormData()` → honeypot → form age →
   field validation → `sendEmail()`.
3. Every outcome emits a redirect response directly (`emitResponse()` +
   `exit`), so no further page rendering happens after a submission.
4. Otherwise the template renders with `data`, `errors`, `status`, `route`,
   `csrf_token`, `form_time`, `altcha_challenge`, `honeypot_fields`,
   `copy_enabled`, `copy_checked`. `button=reset` clears data and errors.

## Key mechanisms

- **CSRF (stateless double-submit):** token is
  `timestamp:nonce:HMAC(token:...)`, cookie `herbie_contact_csrf` is
  `timestamp:nonce:HMAC(cookie:...)`, both HMAC-SHA256 with `csrf.secret`,
  distinct prefixes. The cookie is issued for the token created during the
  same render (`ResponseGeneratedEvent` listener) and must match nonce and
  timestamp on submission; nonce is 16 random bytes hex. The token is cached
  per plugin instance, so form and cookie always pair up.
- **ALTCHA:** `Altcha(secret, secret)` with PBKDF2; challenge counter is
  random (5000–10000), expiry from `captcha.ttlSeconds`. Verification
  catches all throwables and returns false.
- **Secrets:** `getRequiredSecret()` throws `RuntimeException` when the value
  is empty or an unreplaced `<placeholder>` from config templates.
- **Clamping:** all numeric options go through `configClampedInt()` with the
  ranges from `config.php` (out-of-range values clamp silently).
- **Rate limit:** counter `contact_rate_md5(ip)` in the PSR-16 cache, IP from
  `REMOTE_ADDR`; cache errors fail open (allowed). Note `set()` resets the
  TTL on every submission, so the window slides.
- **Honeypots:** names validated against
  `/^[A-Za-z][A-Za-z0-9_-]*$/` minus a reserved list (`name`, `email`,
  `message`, `form_time`, `csrf_token`, `altcha`, `button`, `send_copy`);
  empty result falls back to `phone`/`website`.
- **Input filtering:** known fields only; `name`/`message`/honeypots via
  `strip_tags()`, email via `FILTER_SANITIZE_EMAIL`, `form_time` digits only,
  `send_copy` via boolean filter.
- **Timing:** `form_time` must be within
  `form.minAgeSeconds`..`form.maxAgeSeconds` (age checks only, no
  future-timestamp check beyond that).

## Mail

- `createMailer()`: PHPMailer in exception mode, always SMTP, settings from
  `plugins.contact.smtp` (`SMTPSecure` = `encryption`, may be empty).
- Plain text only (`isHTML(false)`, no AltBody) so line breaks survive.
- Main mail: From = recipient, To = recipient, Reply-To = submitter.
  Recipient and submitter addresses must pass `FILTER_VALIDATE_EMAIL`, else
  no send. Failures are logged as errors and reported as `failed`.
- Copy mail (only after successful delivery, only with `copy.enabled` and
  checked `send_copy`): From = recipient, To = submitter, Reply-To =
  recipient, translated subject/intro. Copy failures are logged as warnings
  and never change the submission result.

## Configuration pointers

Defaults and ranges: `config.php`. User-facing explanation of every option,
spam checks and template requirements: [README.md](README.md).

## Scope and tests

- Scope: one form per page render; no file uploads, no persistence, no
  per-user state. Submission handling terminates the request (redirect +
  `exit`) instead of returning a response through the middleware chain.
- Tests: `tests/unit/ContactPluginTest.php`,
  `tests/unit/ContactFormStyleTest.php`.
