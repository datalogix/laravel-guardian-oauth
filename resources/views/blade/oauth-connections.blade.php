<x-guardian::card
    page="oauth-connections"
    :title="__('Connected accounts')"
    :description="__('Link the accounts you use to log in, or remove them.')"
    wide
>
    @error('oauth')
        <x-guardian::alert variant="danger">{{ $message }}</x-guardian::alert>
    @enderror

    <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
        @foreach ($connections as $connection)
            <li wire:key="{{ $connection['provider'] }}" class="flex items-center justify-between gap-4 py-3 text-sm">
                <div>
                    <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ $connection['label'] }}</p>
                    <p class="text-zinc-600 dark:text-zinc-400">
                        {{ $connection['linked'] ? ($connection['email'] ?? __('Linked')) : __('Not linked') }}
                    </p>
                </div>

                @if ($connection['linked'])
                    <button
                        type="button"
                        wire:click="unlink({{ Js::from($connection['provider']) }})"
                        wire:confirm="{{ __('Unlink your :provider account?', ['provider' => $connection['label']]) }}"
                        wire:loading.attr="disabled"
                        class="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                    >
                        {{ __('Unlink') }}
                    </button>
                @else
                    {{-- A plain form: the browser has to follow the redirect to the provider. --}}
                    <form method="POST" action="{{ $connection['linkUrl'] }}">
                        @csrf
                        <button
                            type="submit"
                            class="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                        >
                            {{ __('Link account') }}
                        </button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
</x-guardian::card>
