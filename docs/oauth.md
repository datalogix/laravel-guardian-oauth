# Social login

Social login for Laravel Guardian: log in and register with any [Laravel Socialite](https://laravel.com/docs/socialite) provider, and a page to link or unlink them.

## Installation

```bash
composer require datalogix/laravel-guardian-oauth
```

Add the plugin to each fortress that offers the providers, then run `php artisan migrate`:

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(OAuthPlugin::make(
    providers: ['google', 'github'],
    // GitHub doesn't say whether the e-mail is verified: without this, it creates no accounts.
    emailVerifiedUsing: fn ($user, array $raw, string $provider) => $provider === 'github' ? true : null,
)));
```

- Set `client_id` and `client_secret` of each provider in `config/services.php`. A provider without them throws an `OAuthConfigurationException` on boot.
- Register the callback `/oauth/{provider}/callback`, under the path of the fortress, with the provider. `OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('google')` gives it. The `redirect` of `config/services.php` is ignored.

## Logging in and registering

The login and registration pages get a button for each provider.

- A linked provider account logs its user in. The other steps of the fortress, like two-factor, still apply. "Remember me" is not used.
- A new e-mail gets an account when the fortress has registration, or with `createUserIfMissing: true`. The provider must say the e-mail is verified.
- When something is missing, like a document number or the terms to accept, the user [completes the registration](#completing-the-registration) on a page of its own.

When the e-mail already belongs to an account, `emailCollisionPolicy` decides:

| `OAuthEmailCollisionPolicy`                 | What happens                                                                                                                      |
| ------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| `DenyWithError` (`deny_with_error`)         | The login fails, saying the e-mail is taken. The default.                                                                         |
| `RequireManualLink` (`require_manual_link`) | The user logs in with the password, then links the provider in [connected accounts](#connected-accounts).                         |
| `LinkExisting` (`link_existing`)            | Links the provider and logs in, only when both the provider and the local account verified the e-mail. Otherwise the login fails. |

### Options of a provider

A provider given by name takes options:

```php
OAuthPlugin::make(providers: [
    'google' => ['scopes' => ['https://www.googleapis.com/auth/calendar.readonly'], 'with' => ['prompt' => 'select_account']],
    'google-admin' => ['driver' => 'google', 'label' => 'Google'],
    'github',
])
```

| Option   | Default                | Description                                            |
| -------- | ---------------------- | ------------------------------------------------------ |
| `scopes` | none                   | Added to those the Socialite driver asks for           |
| `with`   | none                   | More parameters of the redirect to the provider        |
| `driver` | the name               | The Socialite driver, for a provider with another name |
| `config` | `services.{name}`      | A configuration key, or the array itself               |
| `label`  | the name of the driver | The text of the button                                 |

- The config may use `key` for `client_id`, and `secret` or `private_key` for `client_secret`.
- A name has at most 50 characters.
- PKCE is on for every driver that supports it.
- Providers that post the callback (`response_mode=form_post`), like Apple, work with the same callback URL.

### Verified e-mails

An account is created, or linked by `LinkExisting`, only for an e-mail the provider says is verified: the `email_verified` or `verified_email` claim. A `verified` claim alone is not trusted, as it may be about the account.

`emailVerifiedUsing` decides for the providers that send no such claim. Return `null` for the others, so their claim still counts. Returning `false` refuses the e-mail.

The local account of `LinkExisting` must be verified too: `hasVerifiedEmail()` on a `MustVerifyEmail` model, or a filled `email_verified_at` on another. Otherwise whoever registered first with that e-mail would share the account.

When the login stops at a step like two-factor, the provider is linked only once the step is passed.

### Who can log in

`allowUsing` refuses provider accounts. One it refuses neither logs in, registers nor is linked:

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

### Completing the registration

New users go through this page when:

- their identifier can't be made up, like a CPF;
- or the fortress has fields of its own on the registration form ([`registrationField()`](https://github.com/datalogix/laravel-guardian/blob/main/docs/login.md#registration)), like the terms of the [privacy plugin](https://github.com/datalogix/laravel-guardian-privacy/blob/main/docs/privacy.md).

They have 10 minutes (`oauthCompleteRegistrationExpireSeconds`). The account is created only when they finish.

If you publish the page:

- The Livewire view gets `$provider`, `$email` and `$asksIdentifier`, and binds `identifier` and `fields.{name}`.
- The Inertia page gets `provider`, `email`, `asksIdentifier`, `identifierField` and `fields`, with the props of the registration page.
- `$provider` is the name in Livewire (`github`) and the label in Inertia (`GitHub`). `OAuthPlugin::get()->getOAuthProviderLabel($provider)` gives the label.
- Show the `oauth` error above the form, and the `register.fields` slot in it.

### Calling the provider

With `storeTokens: true`, the plugin keeps the tokens and gives one to call the provider for the user:

```php
$token = OAuthPlugin::get()->getOAuthAccessToken($user, 'google');
```

- An expired token is renewed with the refresh token first.
- It is `null` when there is none, or the provider refuses to renew it: the user then links the provider again.
- Google only sends a refresh token with `'with' => ['access_type' => 'offline']`, and on the first consent. The one kept stays when a later login brings none. Add `'prompt' => 'consent'` to always get a new one.

### Your own controller

`oauthRouteAction` takes a controller class with `redirect()` and `callback()`. A closure or a `[class, method]` array throws an `InvalidArgumentException`.

Extend `Datalogix\GuardianOAuth\Http\Controllers\OAuthController`. With another controller, `oauthConnections` throws on boot, and the password confirmation page offers no provider.

Only `redirect()` and `callback()` of your class are used. The routes that start a link or a confirmation, and the posted callback, always use the controller of the plugin.

## Connected accounts

`oauthConnections: true` adds `/account/connections`, where logged-in users link and unlink providers.

- The fortress needs `passwordConfirmation()` (every preset has it): linking and unlinking ask for the password first.
- The last provider can't be unlinked while it is the only way to log in.
- A linked provider the fortress no longer offers is still listed, to be unlinked.
- Linking starts with a POST to `/account/connections/{provider}/link`, with the CSRF token, so another site can't start it. After confirming the password, the user comes back to the page and links from there.

If you published the page, link with a POST to `linkUrl`, not with a link to it, which gets a 405:

- In Livewire, a plain form: `<form method="POST" action="{{ $connection['linkUrl'] }}">` with `@csrf`. A `form-action` in your Content Security Policy must allow the provider.
- In Inertia, `router.post(connection.linkUrl)`.

## Password confirmation

The password confirmation page offers the providers linked to the user, so someone who never chose a password can confirm. `Guardian::passwordConfirmationMethod()` is then `oauth`.

- With the [account plugin](https://github.com/datalogix/laravel-guardian-account/blob/main/docs/account.md), the user can then choose a password without typing the current one, within 10 minutes and for one change.
- Confirming starts with a POST to `/oauth/{provider}/confirm`, with the CSRF token, so another site can't start it.
- **The provider may not ask for anything** when its own session is still open in the browser. Whoever uses an unlocked computer could then confirm and choose a new password, even for a user who has one.

If you published the buttons, post to the `url` of a provider whose `method` is `post`. Only those of this page have it; the others stay links.

- In Livewire (`guardian::oauth-providers`), a plain form with `@csrf`. A `form-action` in your Content Security Policy must allow the provider.
- In Inertia (`OAuthProviders`), `router.post(provider.url)`.

## Options

| Option                                   | Default          | Description                                                                                      |
| ---------------------------------------- | ---------------- | ------------------------------------------------------------------------------------------------ |
| `providers`                              | none             | Socialite drivers, by name or with [options](#options-of-a-provider)                             |
| `oauth`                                  | on               | `false` turns logging in with a provider off, and the pages with it                              |
| `createUserIfMissing`                    | as registration  | Create an account for a new e-mail                                                               |
| `emailCollisionPolicy`                   | `DenyWithError`  | What to do when the e-mail has an account: a case or its value                                   |
| `emailVerifiedUsing`                     | provider's claim | `true` or `false` tells whether the e-mail is verified; `null` leaves it to the provider's claim |
| `allowUsing`                             | everyone         | `false` refuses a provider account                                                               |
| `userAttributesUsing`                    | none             | More attributes for the users created                                                            |
| `storeTokens`                            | `false`          | Keep the provider's tokens, encrypted                                                            |
| `oauthCompleteRegistrationExpireSeconds` | `600`            | Time to complete the registration; `false` for no limit                                          |
| `oauthConnections`                       | off              | The connected accounts page. Any `oauthConnections*` option turns it on too                      |

`emailVerifiedUsing`, `allowUsing` and `userAttributesUsing` get `($user, array $raw, string $provider)`: the Socialite user, the provider's raw data and the provider's name.

`oauthRouteSlug`, `oauthCompleteRegistrationRouteSlug`, `oauthConnectionsRouteSlug`, `oauthConnectionsLayout`... : see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page).

- `oauth*` has no `Layout` nor `Aliases`, as it only redirects. Its `RouteAction` must be a controller class: see [your own controller](#your-own-controller).
- `oauthCompleteRegistration*` has no toggle nor `RouteAction`: it follows `oauth`.
- Attempts a minute by default: 30 for `oauthMaxAttempts`, 5 for `oauthCompleteRegistrationMaxAttempts`, 10 for `oauthConnectionsMaxAttempts`.

The config `guardian-oauth.tables.identities` names the table (`guardian_oauth_identities`). Don't rename it after migrating.

## Pages

| Key                           | Livewire component          | Inertia page                         |
| ----------------------------- | --------------------------- | ------------------------------------ |
| `oauth-complete-registration` | `OAuthCompleteRegistration` | `Guardian/OAuthCompleteRegistration` |
| `oauth-connections`           | `OAuthConnections`          | `Guardian/OAuthConnections`          |

The buttons are the `guardian::oauth-providers` view in Livewire, and the `OAuthProviders` and `OAuthError` components of the `slots` folder in Inertia.

## Account events and users' data

| Event (`OAuthAccountEvent`) | Security event | When                                         |
| --------------------------- | -------------- | -------------------------------------------- |
| `oauth_linked`              | yes            | A provider was linked to an existing account |
| `oauth_unlinked`            | yes            | A provider was unlinked                      |

Both have the `provider` in their details. Logins are recorded with the `oauth` method, and registrations with `oauth_register`.

The data export of a user has an `oauth` section with the linked providers, never the tokens. Deleting a user deletes its links; a soft deleted user keeps them, but loses the tokens.

## Documentation

- [Using a plugin](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#using-a-plugin).
- [Publishing](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing): this plugin's own tags are `guardian-oauth-config` and `guardian-oauth-lang`.
