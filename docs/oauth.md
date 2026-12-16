# Social login

> Social login for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): log in and register with any [Laravel Socialite](https://laravel.com/docs/socialite) provider, and a page to link or unlink them.

## Installation

```bash
composer require datalogix/laravel-guardian-oauth
php artisan migrate
```

The migration adds the table of the linked providers, loaded while `oauth` is on. Add the plugin to a fortress, with its providers:

```php
use Datalogix\GuardianOAuth\OAuthPlugin;

Fortress::make()->product()->default()->plugin(OAuthPlugin::make(providers: ['google', 'github']));
```

- Set `client_id` and `client_secret` of each provider in `config/services.php`. A provider without them throws an `OAuthConfigurationException` on boot.
- Register the callback `/oauth/{provider}/callback`, under the path of the fortress, with the provider. `OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('google')` gives it. The `redirect` of `config/services.php` is ignored.

## Logging in and registering

The login and registration pages get a button for each provider.

- A linked provider account logs its user in. The other steps of the fortress, like two-factor, still apply. "Remember me" is not used.
- A new e-mail gets an account when the fortress has registration, or with `createUserIfMissing: true`. The provider must say the e-mail is [verified](#verified-e-mails).
- When something is missing, like a document number or the terms to accept, the user [completes the registration](#completing-the-registration) on a page of its own.

When the e-mail already belongs to an account, `emailCollisionPolicy` decides:

| `OAuthEmailCollisionPolicy`                 | What happens                                                                                                                                                                                                                       |
| ------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `DenyWithError` (`deny_with_error`)         | The login fails, saying the e-mail is taken. The default.                                                                                                                                                                          |
| `RequireManualLink` (`require_manual_link`) | The login fails, and the user logs in with the password, then links the provider in [connected accounts](#connected-accounts). Needs `oauthConnections: true`, or validating the fortress throws an `OAuthConfigurationException`. |
| `LinkExisting` (`link_existing`)            | Links the provider and logs in, only when both the provider and the local account verified the e-mail. Otherwise the login fails.                                                                                                  |

### Options of a provider

A provider given by name takes options:

```php
OAuthPlugin::make(providers: [
    'google' => ['scopes' => ['https://www.googleapis.com/auth/calendar.readonly'], 'with' => ['prompt' => 'select_account']],
    'google-admin' => ['driver' => 'google', 'label' => 'Google'],
    'github',
])
```

| Option           | Default                | Description                                                                             |
| ---------------- | ---------------------- | --------------------------------------------------------------------------------------- |
| `scopes`         | none                   | Added to those the Socialite driver asks for                                            |
| `with`           | none                   | More parameters of the redirect to the provider                                         |
| `driver`         | the name               | The Socialite driver, for a provider with another name                                  |
| `config`         | `services.{name}`      | A configuration key, or the array itself                                                |
| `label`          | the name of the driver | The text of the button                                                                  |
| `reauthenticate` | by driver              | Added to `with` when [confirming the password](#password-confirmation); `[]` sends none |

- The config may use `key` for `client_id`, and `secret` or `private_key` for `client_secret`.
- A name has at most 50 characters.
- PKCE is on for every driver that supports it.
- Providers that post the callback (`response_mode=form_post`), like Apple, work with the same callback URL. What they post is kept for 5 minutes on [`guardian.cache_store`](https://github.com/datalogix/laravel-guardian/blob/main/docs/fortresses.md#configuration), and used once: only its key goes in the URL of the callback, so the code and the user's data stay out of logs and the browser's history.

### Verified e-mails

An account is created, or linked by `LinkExisting`, only for an e-mail the provider says is verified: the `email_verified` or `verified_email` claim. A `verified` claim alone is not trusted, as it may be about the account.

`emailVerifiedUsing` decides for the providers that send no such claim. Return `null` for the others, so their claim still counts. Returning `false` refuses the e-mail. GitHub, for one, doesn't say: without this, it creates no accounts.

```php
OAuthPlugin::make(providers: ['google', 'github'], emailVerifiedUsing: fn ($user, array $raw, string $provider) => $provider === 'github' ? true : null)
```

The local account of `LinkExisting` must be verified too: `hasVerifiedEmail()` on a `MustVerifyEmail` model, or a filled `email_verified_at` on another. Otherwise whoever registered first with that e-mail would share the account.

When the login stops at a step like two-factor, the provider is linked only once the step is passed.

### Who can log in

`allowUsing` refuses provider accounts: return `false` for one, and it neither logs in, registers nor is linked:

```php
OAuthPlugin::make(providers: ['google'], allowUsing: fn ($user, array $raw) => ($raw['hd'] ?? null) === 'company.com')
```

`createUserIfMissing: false` lets only existing accounts in.

### New users

`userAttributesUsing` adds attributes to the user created, even those not `$fillable`:

```php
OAuthPlugin::make(providers: ['google'], userAttributesUsing: fn ($user, array $raw) => ['avatar' => $user->getAvatar(), 'locale' => $raw['locale'] ?? null])
```

It can replace the name, but not the e-mail, the identifier, the password or `email_verified_at`.

A fortress that creates users this way:

- needs `emailVerification()` when its model is `MustVerifyEmail`;
- needs an `email` column, even when users log in with another identifier.

A username, or another identifier that `canBeGenerated()`, is made from the nickname, name or e-mail of the provider.

`emailVerifiedUsing`, `allowUsing` and `userAttributesUsing` get `($user, array $raw, string $provider)`: the Socialite user, the provider's raw data and the provider's name.

### Completing the registration

New users go through the [`oauth-complete-registration` page](#pages) when:

- their identifier can't be made up, like a CPF;
- or the fortress has fields of its own on the registration form ([`registrationField()`](https://github.com/datalogix/laravel-guardian/blob/main/docs/writing-plugins.md#features-and-pages)), like the terms of the [privacy plugin](https://github.com/datalogix/laravel-guardian-privacy/blob/main/docs/privacy.md).

They have `oauthCompleteRegistrationExpireSeconds` (600). The account is created only when they finish.

### Calling the provider

With `storeTokens: true`, the plugin keeps the tokens, encrypted, and gives one to call the provider for the user:

```php
$token = OAuthPlugin::get()->getOAuthAccessToken($user, 'google');
```

- An expired token is renewed with the refresh token first.
- It is `null` when there is none, or the provider refuses to renew it: the user then links the provider again.
- Google only sends a refresh token with `'with' => ['access_type' => 'offline']`, and on the first consent. The one kept stays when a later login brings none. Add `'prompt' => 'consent'` to always get a new one.

### Your own controller

`oauthRouteAction` takes a controller class with `redirect()` and `callback()`. A closure or a `[class, method]` array throws an `InvalidArgumentException`.

Extend `Datalogix\GuardianOAuth\Http\Controllers\OAuthController`. With another controller, `oauthConnections` throws an `OAuthConfigurationException` on boot, and the password confirmation page offers no provider.

Only `redirect()` and `callback()` of your class are used. The routes that start a link or a confirmation, and the posted callback, always use the controller of the plugin.

## Connected accounts

`oauthConnections: true` adds the [`oauth-connections` page](#pages), where logged-in users link and unlink providers.

- The fortress needs `passwordConfirmation()` (every preset has it): linking and unlinking ask for the password first. Without it, booting throws a `PasswordConfirmationConfigurationException`.
- The last provider can't be unlinked while it is the only way to log in.
- A linked provider the fortress no longer offers is still listed, to be unlinked.
- Linking starts with a POST to `/account/connections/{provider}/link`, with the CSRF token, so another site can't start it. After confirming the password, the user comes back to the page and links from there.

## Password confirmation

The password confirmation page offers the providers linked to the user, so someone who never chose a password can confirm. `Guardian::passwordConfirmationMethod()` is then `oauth`.

- With the [account plugin](https://github.com/datalogix/laravel-guardian-account/blob/main/docs/account.md), the user can then choose a password without typing the current one only in a fortress without a password reset: with one, a user who never chose a password uses "Forgot your password?".
- Confirming starts with a POST to `/oauth/{provider}/confirm`, with the CSRF token, so another site can't start it.
- The provider is asked to authenticate the user again, with the `reauthenticate` parameters of the provider, so its open session in the browser doesn't confirm by itself. By default, `prompt=login` and `max_age=0` for the drivers `microsoft`, `azure`, `keycloak`, `okta` and `auth0`, and `auth_type=reauthenticate` for `facebook`. Set them for another provider that accepts them, or `[]` for one that refuses them:

```php
OAuthPlugin::make(providers: [
    'company' => ['driver' => 'keycloak', 'reauthenticate' => []],
    'zitadel' => ['reauthenticate' => ['prompt' => 'login', 'max_age' => '0']],
])
```

- **Other providers may not ask for anything** when their own session is still open in the browser, like Google, which supports neither `prompt=login` nor `max_age`, and GitHub. Whoever uses an unlocked computer could then confirm and choose a new password, even for a user who has one.

## Users' data

The data export of a user has an `oauth` section with the linked providers, never the tokens. Deleting a user deletes its links; a soft deleted one keeps them, but loses the tokens (see [deleted users](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#deleted-users)).

## Options

| Option                                   | Default         |                                                                                                            |
| ---------------------------------------- | --------------- | ---------------------------------------------------------------------------------------------------------- |
| `providers`                              | none            | Socialite drivers, by name or with [options](#options-of-a-provider)                                       |
| `oauth`                                  | `true`          | `false` turns logging in with a provider off, and the pages with it                                        |
| `createUserIfMissing`                    | `null`          | Create an account for a new e-mail; `null` follows the registration of the fortress                        |
| `emailCollisionPolicy`                   | `DenyWithError` | [What to do](#logging-in-and-registering) when the e-mail has an account: a case or its value              |
| `emailVerifiedUsing`                     | `null`          | [Whether the e-mail is verified](#verified-e-mails): `true` or `false`, or `null` for the provider's claim |
| `allowUsing`                             | `null`          | [Return `false`](#who-can-log-in) to refuse a provider account                                             |
| `userAttributesUsing`                    | `null`          | More [attributes for the users created](#new-users)                                                        |
| `storeTokens`                            | `false`         | Keep the provider's tokens, encrypted, to [call the provider](#calling-the-provider)                       |
| `oauthCompleteRegistrationExpireSeconds` | `600`           | Time to [complete the registration](#completing-the-registration); `false` for no limit                    |
| `oauthConnections`                       | `false`         | The [connected accounts](#connected-accounts) page                                                         |

The routes and pages take [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page), prefixed `oauth`, `oauthCompleteRegistration` and `oauthConnections`; see [Pages](#pages) for what each leaves out.

## Pages

| Prefix                      | Path                           | Route name                         | Attempts a minute |
| --------------------------- | ------------------------------ | ---------------------------------- | ----------------- |
| `oauth`                     | `/oauth/{provider}/…`          | `auth.oauth.*`                     | 30                |
| `oauthCompleteRegistration` | `/oauth/complete-registration` | `auth.oauth.complete-registration` | 5                 |
| `oauthConnections`          | `/account/connections`         | `auth.account.connections`         | 10                |

- **`oauth`** has no page, only routes: `redirect` and `callback` (GET, and POST for the providers that post it), and `confirm` (POST). Its response, once logged in, is Guardian's `LoginResponse`. It has no `Layout` nor `Aliases`, and its `RouteAction` must be a [controller class](#your-own-controller). `getOAuthFeature()->getRedirectUrl($provider)` and `getCallbackUrl($provider)` give the URLs.
- **`oauth-complete-registration`** (`OAuthCompleteRegistration` in Livewire, `Guardian/OAuthCompleteRegistration` in Inertia) [completes the registration](#completing-the-registration). It has no toggle nor `RouteAction`: it follows `oauth`.
- **`oauth-connections`** (`OAuthConnections`, `Guardian/OAuthConnections`) lists the [connected accounts](#connected-accounts). It is listed in the [pages of a logged-in user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#pages-of-a-logged-in-user) as "Connected accounts", at order 50, not dangerous. `OAuthPlugin::get()->getOAuthConnectionsUrl()` gives its URL.

The buttons are added as [slots](https://github.com/datalogix/laravel-guardian/blob/main/docs/writing-plugins.md#features-and-pages) named `oauth`: `login.after`, `register.after` and `confirm-password.after` (the `guardian::oauth-providers` view in Livewire, `OAuthProviders` in Inertia), and the errors in `login.before` and `confirm-password.before` (`OAuthError`, Inertia only).

### Published pages

- The completing page gets `$provider`, `$email` and `$asksIdentifier` in Livewire, binding `identifier` and `fields.{name}`. In Inertia, `provider`, `email`, `asksIdentifier`, `identifierField` and `fields`, with the props of the registration page. Show the `oauth` error above the form, and the `register.fields` slot in it.
- `$provider` is the name in Livewire (`github`) and the label in Inertia (`GitHub`). `OAuthPlugin::get()->getOAuthProviderLabel($provider)` gives the label.
- Linking a provider on the connections page (`linkUrl`), and confirming the password with one (the `url` of a provider whose `method` is `post`, only on that page), are POSTs: a link gets a 405. In Livewire, a plain form with `@csrf`, like `<form method="POST" action="{{ $connection['linkUrl'] }}">`; a `form-action` in your Content Security Policy must allow the provider. In Inertia, `router.post(connection.linkUrl)` or `router.post(provider.url)`.

## Account events

| Value            | Case                               | Security event | Details    |
| ---------------- | ---------------------------------- | -------------- | ---------- |
| `oauth_linked`   | `OAuthAccountEvent::OAuthLinked`   | yes            | `provider` |
| `oauth_unlinked` | `OAuthAccountEvent::OAuthUnlinked` | yes            | `provider` |

Both are kept and sent by default, and `provider` is the label of the provider (`GitHub`), not its name. Logins are recorded with the `oauth` method, and registrations with `oauth_register`, with the same `provider`. See [account events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events) and [security events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events). The [notifications plugin](https://github.com/datalogix/laravel-guardian-notifications/blob/main/docs/notifications.md) sends them to the user.

## Configuration

| Key                 | Default                     |                                                                    |
| ------------------- | --------------------------- | ------------------------------------------------------------------ |
| `tables.identities` | `guardian_oauth_identities` | The table of the linked providers. Don't rename it after migrating |

## Publishing

It publishes with [the tags of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing), plus `guardian-oauth-config` and `guardian-oauth-lang`.
