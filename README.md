# Laravel Guardian OAuth

> Social login for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): sign in and sign up with any [Laravel Socialite](https://laravel.com/docs/socialite) provider, and a page to link or unlink them.

## Installation

```bash
composer require datalogix/laravel-guardian-oauth
```

It brings Laravel Socialite. Configure the providers in `config/services.php`, add the plugin to each fortress that offers them, and run the migrations:

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianOAuth\OAuthPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(OAuthPlugin::make(providers: ['google', 'github'])));
```

```bash
php artisan migrate
```

Its options are the named arguments of `make()`. `OAuthPlugin::get()` is the plugin of the current fortress, and `OAuthPlugin::for($fortress)` the one of a given fortress. `configure()` changes its options later, with the same arguments: only those passed change.

The login, sign-up and password confirmation pages offer a button for each provider, and show what went wrong with one above their form.

## Signing in

Signing in with a provider doesn't use "remember me". The plugin turns on PKCE for every provider whose Socialite driver supports it. The provider tokens are not kept, unless asked for with `storeTokens: true` (encrypted, in the `oauth_identities` table).

When the provider account isn't linked yet, and no account has its e-mail, the plugin makes one, on a fortress with sign-up. Without it, like one whose accounts the application makes, nobody gets an account through a provider, unless asked for with `createUserIfMissing: true`. When the login is a username, it is made from the nickname, name or e-mail given by the provider, with letters and numbers only. To only sign in accounts that already exist:

```php
OAuthPlugin::make(providers: ['google'], createUserIfMissing: false)
```

Social login only creates accounts for verified e-mails. Socialite's GitHub driver sends no verified claim, so tell the plugin with `emailVerifiedUsing`:

```php
OAuthPlugin::make(providers: ['github'], emailVerifiedUsing: fn ($user, array $raw, string $provider) => $provider === 'github')
```

A fortress that creates users this way, of a `MustVerifyEmail` model, needs `emailVerification()`, like one with sign-up; and one signing in with another login than the e-mail needs an `email` column.

When the provider e-mail already belongs to an account, `emailCollisionPolicy` decides, as an `OAuthEmailCollisionPolicy` case or its value (`deny_with_error`, `require_manual_link`, `link_existing`). Only `LinkExisting` links an existing account by its e-mail:

- `OAuthEmailCollisionPolicy::DenyWithError` (default): signing in fails, saying the e-mail is taken;
- `RequireManualLink`: users sign in with their password, then link the provider from [connected accounts](#connected-accounts);
- `LinkExisting`: the provider is linked to that account, and signs it in.

`LinkExisting` links only when the provider says its e-mail is verified, and the local account verified it too: `hasVerifiedEmail()` on a `MustVerifyEmail` model, or a filled `email_verified_at` column on another. Otherwise whoever signed up with that e-mail would keep their password after the link. Users of an unverified account sign in with their password, or reset it, and link the provider from [connected accounts](#connected-accounts). It records the `oauth_linked` [security event](#security-events):

```php
use Datalogix\GuardianOAuth\Enums\OAuthEmailCollisionPolicy;

OAuthPlugin::make(providers: ['google'], emailCollisionPolicy: OAuthEmailCollisionPolicy::LinkExisting)
OAuthPlugin::make(providers: ['google'], emailCollisionPolicy: 'link_existing')
```

When signing an existing account in with a provider stops at an authentication step, like a second factor, the provider is linked to it (or its tokens and e-mail updated) only once the step is passed, and only then is the security event recorded: abandoning the step links nothing.

### Completing the registration

When the login is a CPF or a CNPJ, which no provider gives, new users type it on a page of its own, within 10 minutes (`completeRegistrationExpireSeconds`, or `false` for no limit). The page exists only while signing in with a provider is on, and its published Livewire view gets the `$provider` and the `$email`. Its route, response, limit and layout are the `completeRegistration*` options:

```php
use Datalogix\Guardian\Framework\Livewire\Layout;

OAuthPlugin::make(providers: ['github'], completeRegistrationRouteSlug: 'oauth/finish', completeRegistrationLayout: Layout::Split)
```

## Connected accounts

A page where signed-in users link the providers to their account, or unlink them, listed among the [pages of a signed-in user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#pages-of-a-signed-in-user) (`Guardian::getSignedInPages()`):

```php
Fortress::make()->basic()->plugin(OAuthPlugin::make(providers: ['google', 'github'], connections: true))
```

It lives at `/account/connections` (`OAuthPlugin::get()->oauthConnectionsUrl()`). Its route, response, limit and layout are the `connections*` options (`connectionsRouteSlug`, `connectionsLayout`...), which turn it on too. Linking and unlinking ask for the password to be confirmed first, so the fortress needs `passwordConfirmation()`, which every preset has, and record a [security event](#security-events).

Both come back through the callback, which only the plugin's `OAuthController` handles for a signed-in user. With a controller of your own in `routeAction`, extend it: otherwise the page is refused on boot, and the confirmation page offers no provider. Linking comes back through the callback of the provider you already registered. The last provider can't be unlinked without a password reset in the fortress, as users created by a provider don't know their password.

It is also how users link an account when `emailCollisionPolicy` is `RequireManualLink`: they sign in with their password, then link the provider.

## Password confirmation

Users who signed up with a provider confirm who they are with it: the confirmation page offers the providers linked to them, and `Guardian::passwordConfirmedVia()` is then `oauth`. Right after it, within 10 minutes and for one change, updating the password doesn't ask for the current one. That is how users who signed up with a provider, and never chose a password, choose one.

## Security events

Linking a provider to an account or unlinking it (`oauth_linked`, `oauth_unlinked`) changes the security of the account: these [account events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events) are security events, with the `provider` in their details, so a plugin sending security events tells the user of them, like by e-mail. They are `OAuthAccountEvent` cases, recorded once each through `AccountEventRecorded` and telling themselves (`isSecurityEvent()`, `label()`, `lines()`): turn one off where they are sent, by its case or its value.

Like the sign-ins and sign-ups with a provider ("Signed in with GitHub"), they are kept in the account activity when the activity plugin is installed.

## Users' data

The data export of a user gets the linked providers (`connected_accounts`), never their tokens. When a user is deleted, its linked providers go too; a soft deleted one keeps them, but loses its tokens at once.

## Pages

| Key | Livewire component | Inertia page |
| --- | --- | --- |
| `oauth-complete-registration` | `OAuthCompleteRegistration` | `Guardian/OAuthCompleteRegistration` |
| `oauth-connections` | `OAuthConnections` | `Guardian/OAuthConnections` |

The buttons are the `guardian::oauth-providers` view in Livewire, and the `OAuthProviders` and `OAuthError` components of the `slots` folder in Inertia.

The redirect has no page, so no `layout`. Its route is `/oauth/{provider}` (`routeSlug`, `routeName`, `routeAction`), with a limit of attempts (`maxAttempts`).

A provider of `providers` without `services.{provider}.client_id` (or `key`) and `client_secret` (or `secret`) throws an `OAuthProviderNotConfiguredException` when the fortresses are validated; an unknown `emailCollisionPolicy` throws an `OAuthConfigurationException`.

The plugin publishes with the tags of Guardian, so publishing those of Guardian brings its files too: `guardian-views` (Livewire views), `guardian-inertia-vue` and `guardian-inertia-react` (Inertia pages) and `guardian-migrations`. Its config and translations have tags of their own:

```bash
php artisan vendor:publish --tag=guardian-oauth-config
php artisan vendor:publish --tag=guardian-oauth-lang
```

The table is `oauth_identities` (`guardian-oauth.table`), on the connection of `guardian.database_connection`. Don't rename it after migrating: the rollback reads this name. The translations go to `lang/vendor/guardian-oauth`. It ships a Brazilian Portuguese one.

## Testing

```bash
composer test
```

During development, the core is installed from `../laravel-guardian` through a path repository.
