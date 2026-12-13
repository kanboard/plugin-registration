Self-Registration Plugin
========================

This plugin allows people to sign up to Kanboard.

- An email verification is necessary
- A domain restriction can be applied to avoid unwanted users

Author
------

- Frédéric Guillot
- License MIT

Requirements
------------

- Kanboard version >= 1.2.46
- Kanboard configured to send emails

Installation
------------

You have the choice between 3 methods:

1. Install the plugin from the Kanboard plugin manager in one click
2. Download the zip file and decompress everything under the directory `plugins/Registration`
3. Clone this repository into the folder `plugins/Registration`

Note: Plugin folder is case-sensitive.

Documentation
-------------

### Workflow

- From the login page a link to the sign up form is displayed
- The user fills the form (username, name, email...) and submits it; no password is asked at this step
- The user account is created but it's disabled, and an email with an activation link is sent
- The activation link opens a page where the user chooses a password; submitting it enables the account
- Activation links expire after 48 hours

Since the password is chosen from the activation link, only the person who controls the mailbox can use the account.
Opening the link does not change anything by itself, so mail scanners that follow links do not activate accounts.

A pending account whose link has expired stays disabled: an administrator must delete it before the person can sign up again with the same username.

### Limits

To stop the sign-up form from being used to send spam:

- An email address can have only one sign-up waiting for activation. Case and `+tag` suffixes are ignored, so `Bob+1@example.org` counts as `bob@example.org`.
- An IP address can make 5 sign-ups per hour.

Change the IP limit in your `config.php`:

```php
define('REGISTRATION_MAX_SIGNUPS_PER_IP', 5);   // sign-ups per IP address...
define('REGISTRATION_SIGNUP_WINDOW', 3600);     // ...during this many seconds
```

Behind a reverse proxy, set `TRUSTED_PROXY_HEADERS` and `TRUSTED_PROXY_NETWORKS` in Kanboard's configuration: otherwise every visitor has the proxy's IP address and they all share one limit.

The IP address is stored with the pending account and removed when the account is activated (or when an administrator deletes it).

### Domain restriction

From the application settings, you can authorize only the domain name of your organization to avoid anybody to sign up.
