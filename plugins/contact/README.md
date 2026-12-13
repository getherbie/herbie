# Contact

The `contact` plugin adds a contact form with name, email and message fields
to a Herbie website. Submissions are sent by mail and protected by several
lightweight checks against spam (see Spam protection below).

## Installation

The plugin is part of Herbie and needs no separate installation, but it
requires two Composer packages. Herbie throws an exception naming a missing
or outdated package when the plugin is enabled:

~~~bash
composer require phpmailer/phpmailer:^7.0 altcha-org/altcha:^2.4
~~~

Then enable it in `site/config/main.php` (keep the names of any other plugins
you already use):

~~~php
return [
    'enabledPlugins' => 'contact',
];
~~~

## Configuration

The plugin is configured under `plugins.contact`. These are the defaults:

~~~php
return [
    'plugins' => [
        'contact' => [
            'recipient' => 'me@example.com',
            'template' => null,
            'honeypots' => ['phone', 'website'],
            'copy' => [
                'enabled' => false,
                'defaultChecked' => false,
            ],
            'csrf' => [
                'secret' => '',
                'tokenTtlSeconds' => 900,
            ],
            'captcha' => [
                'secret' => '',
                'cost' => 5000,
                'ttlSeconds' => 900,
            ],
            'form' => [
                'minAgeSeconds' => 3,
                'maxAgeSeconds' => 900,
            ],
            'rateLimit' => [
                'maxRequests' => 5,
                'windowSeconds' => 3600,
            ],
            'smtp' => [
                'host' => 'localhost',
                'port' => 587,
                'auth' => false,
                'username' => '',
                'password' => '',
                'encryption' => 'tls',
            ],
        ],
    ],
];
~~~

The options in brief:

- `recipient`: the email address the form is sent to.
- `template`: aliased path to a custom form template; `null` uses the
  built-in template.
- `honeypots`: names of hidden fields that must stay empty. The built-in form
  renders exactly these fields. Names must start with a letter and contain
  only letters, digits, `_` or `-`; empty, invalid or reserved values fall
  back to `phone` and `website`.
- `copy.enabled` shows an opt-in checkbox on the form and, when checked, sends
  a confirmation mail with a copy of the message to the entered address;
  `copy.defaultChecked` sets the initial state of the checkbox. The copy is
  sent only after the original mail was delivered; if it fails, the
  submission is still reported as successful and the error is logged.
- `csrf.secret` and `captcha.secret` are required: rendering the form fails
  while either is empty or still a placeholder. Generate long random values
  and keep them stable — rotating a secret invalidates outstanding forms.
  `csrf.tokenTtlSeconds` (60–3600) is the token and cookie lifetime;
  `captcha.cost` (1000–100000) is the ALTCHA proof-of-work difficulty for
  newly created challenges, and `captcha.ttlSeconds` (60–3600) the challenge
  lifetime. Values outside the given ranges are clamped.
- `form.minAgeSeconds` (0–60) and `form.maxAgeSeconds` (60–3600) bound the
  accepted age of a rendered form.
- `rateLimit.maxRequests` (1–100) and `rateLimit.windowSeconds` (60–86400)
  limit submissions per IP address and window. This requires a PSR-16 cache;
  without one, no limit is applied. The IP is read from `REMOTE_ADDR`, so a
  reverse proxy must set it correctly.
- `smtp` configures the mail transport (`host`, `port`, `auth`, `username`,
  `password`, `encryption` with `tls`, `ssl` or an empty string). The defaults
  (`localhost`, 587, TLS) are only fallbacks and do not send mail on their own.
  Configure `smtp` for your provider and keep credentials out of version
  control.

## Spam protection

Five lightweight checks protect every submission; a failed check rejects the
submission without sending mail (honeypot and form-age failures silently
pretend success):

- **CSRF:** each form render creates a signed token tied to a signed
  per-browser cookie, so no server session is needed. Submissions with a
  missing, expired, altered or mismatched token/cookie pair are rejected —
  browsers must accept cookies for the form to be submittable.
- **ALTCHA proof-of-work:** each render embeds a signed challenge; the
  bundled widget (hosted locally, no third-party scripts) computes the
  solution in the browser. JavaScript must be enabled for this. Submissions
  with a missing, invalid or expired solution are rejected.
- **Honeypots:** the hidden fields listed in `honeypots` must stay empty. If
  a bot fills one of them, the form pretends success and no email is sent.
- **Form age:** the hidden `form_time` field records when the form was
  rendered. Submissions faster than `form.minAgeSeconds` or older than
  `form.maxAgeSeconds` are silently rejected (3 s and 15 min by default).
- **Rate limit:** at most `rateLimit.maxRequests` submissions per
  `rateLimit.windowSeconds` and IP address (5 per hour by default).

Custom templates must keep the hidden fields `csrf_token`, `form_time`, the
`altcha` field created by the widget, and every field listed in `honeypots`,
otherwise these checks cannot work. `contact_form()` passes the CSRF token to
its template as the `csrf_token` variable.

## Usage

The contact form must not be served from cache, because each render creates
dynamic security tokens. Set `cached: false` on the contact page; it is not
necessary to disable page caching globally:

~~~markdown
---
title: Contact form
cached: false
---

# Contact form

Please fill in all fields of the contact form:

{{ contact_form() }}

We can also be reached via email or phone at...
~~~

The form is rendered with the `contact_form()` Twig function. The old
`contact()` name is deprecated since 3.3.0 and will be removed in 4.0.

## More information

A live demo can be viewed at <https://herbie.tebe.ch/contact>.
