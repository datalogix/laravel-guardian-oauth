<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\ForgetsUsers;
use Datalogix\Guardian\Support\Database\HasTable;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianOAuth\Exceptions\OAuthException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Query\Builder;

class OAuthIdentities
{
    use ForgetsUsers, HasTable;

    public function __construct(
        protected OAuthTokenPayload $oauthTokenPayload,
    ) {}

    public function table(): string
    {
        return config('guardian-oauth.tables.identities') ?? 'guardian_oauth_identities';
    }

    public function findAuthenticatableId(Fortress $fortress, string $provider, string $providerUserId, string $authenticatableType): string|int|null
    {
        if (! $this->isAvailable()) {
            return null;
        }

        return $this->query()
            ->where('fortress_id', $fortress->getId())
            ->where('auth_guard', $fortress->getGuard())
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($authenticatableType))
            ->value('authenticatable_id');
    }

    public function link(
        Fortress $fortress,
        Model $user,
        string $provider,
        string $providerUserId,
        ?string $email = null,
        ?string $name = null,
        ?string $avatar = null,
        ?string $accessToken = null,
        ?string $refreshToken = null,
        ?\DateTimeInterface $tokenExpiresAt = null,
    ): void {
        if (! $this->isAvailable()) {
            return;
        }

        $existing = $this->scopeForUser($fortress, $user)->where('provider', $provider)->first(['id', 'provider_user_id']);

        if ($existing !== null && (string) $existing->provider_user_id !== $providerUserId) {
            throw OAuthException::identityAlreadyLinked();
        }

        $this->releaseStaleProviderIdentity($fortress, $user, $provider, $providerUserId);

        $now = now();

        $values = [
            // Rewritten on every link, so a row kept under the class name moves to the morph alias.
            'authenticatable_type' => AuthenticatableType::of($user),
            'provider_user_id' => $providerUserId,
            'email' => $email,
            'name' => $name,
            'avatar' => $avatar,
            'access_token' => $this->oauthTokenPayload->encrypt($accessToken),
            'refresh_token' => $this->oauthTokenPayload->encrypt($refreshToken),
            'token_expires_at' => $tokenExpiresAt,
            'last_used_at' => $now,
            'updated_at' => $now,
        ];

        if ($existing !== null) {
            // Providers like Google send the refresh token on the first consent only: the one kept still renews the new access token.
            if ($accessToken !== null && $refreshToken === null) {
                unset($values['refresh_token']);
            }

            $this->query()->where('id', $existing->id)->update($values);

            return;
        }

        $this->query()->insert([
            ...$values,
            'fortress_id' => $fortress->getId(),
            'auth_guard' => $fortress->getGuard(),
            'authenticatable_id' => UserAttributes::keyOf($user),
            'provider' => $provider,
            'created_at' => $now,
        ]);
    }

    protected function releaseStaleProviderIdentity(Fortress $fortress, Model $user, string $provider, string $providerUserId): void
    {
        $conflicting = $this->query()
            ->where('fortress_id', $fortress->getId())
            ->where('auth_guard', $fortress->getGuard())
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->where(function ($query) use ($user): void {
                $query->whereNotIn('authenticatable_type', AuthenticatableType::candidates($user))
                    ->orWhere('authenticatable_id', '!=', UserAttributes::keyOf($user));
            })
            ->first();

        if (! $conflicting) {
            return;
        }

        if ($this->authenticatableStillExists($conflicting->authenticatable_type, $conflicting->authenticatable_id)) {
            throw OAuthException::identityAlreadyLinked();
        }

        $this->query()->where('id', $conflicting->id)->delete();
    }

    protected function authenticatableStillExists(string $type, string|int $id): bool
    {
        $class = AuthenticatableType::modelClass($type);

        if (! class_exists($class) || ! is_a($class, Model::class, true)) {
            return false;
        }

        $query = $class::query()->whereKey($id);

        // A soft deleted user can be restored, with the providers it had.
        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->exists();
    }

    /**
     * @return array{provider: string, provider_user_id: string, email: ?string, name: ?string, avatar: ?string, access_token: ?string, refresh_token: ?string, token_expires_at: ?string, last_used_at: ?string}|null
     */
    public function find(Fortress $fortress, Model $user, string $provider): ?array
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $row = $this->scopeForUser($fortress, $user)->where('provider', $provider)->first();

        return $row ? $this->hydrate($row) : null;
    }

    /**
     * @return array<string, array{email: ?string, name: ?string, avatar: ?string, linked_at: ?string, last_used_at: ?string}>
     */
    public function linkedTo(Fortress $fortress, Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->scopeForUser($fortress, $user)
            ->orderBy('provider')
            ->get(['provider', 'email', 'name', 'avatar', 'created_at', 'last_used_at'])
            ->mapWithKeys(fn (object $row): array => [$row->provider => [
                'email' => $row->email,
                'name' => $row->name,
                'avatar' => $row->avatar,
                'linked_at' => $row->created_at,
                'last_used_at' => $row->last_used_at,
            ]])
            ->all();
    }

    /**
     * Encrypted, like those of `link()`.
     */
    public function updateTokens(Fortress $fortress, Model $user, string $provider, string $accessToken, ?string $refreshToken, ?\DateTimeInterface $tokenExpiresAt): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        $this->scopeForUser($fortress, $user)->where('provider', $provider)->update([
            'access_token' => $this->oauthTokenPayload->encrypt($accessToken),
            'refresh_token' => $this->oauthTokenPayload->encrypt($refreshToken),
            'token_expires_at' => $tokenExpiresAt,
            'updated_at' => now(),
        ]);
    }

    public function unlink(Fortress $fortress, Model $user, string $provider): bool
    {
        if (! $this->isAvailable()) {
            return false;
        }

        return $this->scopeForUser($fortress, $user)->where('provider', $provider)->delete() > 0;
    }

    /**
     * Keeps the links, so a restored account still logs in with them, but not what acts on the provider.
     */
    public function forgetTokens(Model $user): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        return $this->query()
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->whereIn('authenticatable_id', array_unique([(string) $user->getKey(), UserAttributes::keyOf($user)]))
            ->update(['access_token' => null, 'refresh_token' => null, 'token_expires_at' => null, 'updated_at' => now()]);
    }

    protected function scopeForUser(Fortress $fortress, Model $user): Builder
    {
        return $this->query()
            ->where('fortress_id', $fortress->getId())
            ->where('auth_guard', $fortress->getGuard())
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', UserAttributes::keyOf($user));
    }

    /**
     * @return array{provider: string, provider_user_id: string, email: ?string, name: ?string, avatar: ?string, access_token: ?string, refresh_token: ?string, token_expires_at: ?string, last_used_at: ?string}
     */
    protected function hydrate(object $row): array
    {
        return [
            'provider' => $row->provider,
            'provider_user_id' => $row->provider_user_id,
            'email' => $row->email,
            'name' => $row->name,
            'avatar' => $row->avatar,
            'access_token' => $this->oauthTokenPayload->decrypt($row->access_token, report: true),
            'refresh_token' => $this->oauthTokenPayload->decrypt($row->refresh_token, report: true),
            'token_expires_at' => $row->token_expires_at,
            'last_used_at' => $row->last_used_at,
        ];
    }
}
