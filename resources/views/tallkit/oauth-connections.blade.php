<div class="space-y-6">
    <x-guardian::slot place="oauth-connections.top" />

    <tk:section
        :title="__('Connected accounts')"
        :subtitle="__('Link the accounts you use to log in, or remove them.')"
        :separator="false"
        title:level="1"
    >
        <tk:alert.session />
        <x-guardian::slot place="oauth-connections.before" />

        @error('oauth')
            <tk:alert type="danger" :$message />
        @enderror

        <div class="divide-y divide-zinc-800/10 dark:divide-white/20">
            @foreach ($connections as $connection)
                <div class="flex items-center justify-between gap-4 py-3">
                    <div class="flex items-center gap-3">
                        <tk:icon
                            :name="\Datalogix\GuardianOAuth\Support\OAuth\ProviderIcon::of($connection['driver'])"
                            class="size-5"
                        />

                        <div>
                            <tk:text :label="$connection['label']" weight />
                            <tk:text
                                :label="$connection['linked']
                                    ? ($connection['email'] ?? __('Linked'))
                                    : __('Not linked')"
                                variant="subtle"
                            />
                        </div>
                    </div>

                    @if ($connection['linked'])
                        <tk:button
                            :label="__('Unlink')"
                            :confirm="__('Unlink your :provider account?', ['provider' => $connection['label']])"
                            :action="'unlink('.Js::from($connection['provider']).')'"
                            variant="danger"
                        />
                    @else
                        {{-- A plain form: the browser has to follow the redirect to the provider. --}}
                        <form method="POST" action="{{ $connection['linkUrl'] }}">
                            @csrf
                            <tk:button type="submit" :label="__('Link account')" variant="outline" />
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </tk:section>

    <x-guardian::slot place="oauth-connections.after" />
</div>
