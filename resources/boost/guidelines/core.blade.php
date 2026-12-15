## Laravel Guardian OAuth

`datalogix/laravel-guardian-oauth` adds logging in and registering with Laravel Socialite providers to a Guardian fortress, and a page to link or unlink them.

- Add it per fortress with `->plugin(OAuthPlugin::make(providers: [...]))` and run `php artisan migrate` (the `guardian_oauth_identities` table).
- Each provider needs `client_id` and `client_secret` in `config/services.php` (`services.{name}`). Register the callback `/oauth/{provider}/callback` (`OAuthPlugin::get()->getOAuthFeature()->getCallbackUrl('google')`) with the provider, whatever `redirect` says.
- A provider takes `scopes` and `with`; another name takes `driver`, `config` and `label`.
- Accounts are created only for verified e-mails, on a fortress with registration (`createUserIfMissing` overrides). `emailVerifiedUsing` tells whether an e-mail is verified (GitHub sends no verified claim), or returns `null` to leave it to the claims of the provider, `allowUsing` filters accounts, `storeTokens: true` keeps tokens for `getOAuthAccessToken($user, $provider)`.
- `oauthConnections: true` adds `/account/connections`; it and linking need `passwordConfirmation()` (every preset has it).

@verbatim
```php
use Datalogix\GuardianOAuth\OAuthPlugin;

Fortress::make()->product()->default()->plugin(OAuthPlugin::make(
    providers: ['google', 'github'],
    emailVerifiedUsing: fn ($user, array $raw, string $provider) => $provider === 'github' ? true : null,
    oauthConnections: true,
));
```
@endverbatim
