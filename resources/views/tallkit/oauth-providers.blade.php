{{-- The buttons of the providers, in the after slot of a page, with the error of the last one tried. --}}
@error('oauth')
    <tk:alert type="danger" :$message />
@enderror

@if (filled($providers))
    <tk:separator :label="$separator" />

    @foreach ($providers as $provider)
        @if (($provider['method'] ?? 'get') === 'post')
            {{-- A plain form: the browser has to follow the redirect to the provider. --}}
            <form method="POST" action="{{ $provider['url'] }}">
                @csrf
                <tk:button
                    class="w-full"
                    type="submit"
                    :icon="\Datalogix\GuardianOAuth\Support\OAuth\ProviderIcon::of($provider['driver'])"
                    :label="$provider['label']"
                    variant="outline"
                />
            </form>
        @else
            <tk:button
                class="w-full"
                :href="$provider['url']"
                :icon="\Datalogix\GuardianOAuth\Support\OAuth\ProviderIcon::of($provider['driver'])"
                :label="$provider['label']"
                variant="outline"
            />
        @endif
    @endforeach
@endif
