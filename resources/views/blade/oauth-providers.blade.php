{{-- The buttons of the providers, in the after slot of a page, with the error of the last one tried. --}}
@error('oauth')
    <x-guardian::alert variant="danger">{{ $message }}</x-guardian::alert>
@enderror

@if (filled($providers))
    <div>
        <div class="relative">
            <div class="absolute inset-0 flex items-center" aria-hidden="true">
                <div class="w-full border-t border-zinc-200 dark:border-zinc-700"></div>
            </div>
            <div class="relative flex justify-center text-xs uppercase">
                <span class="bg-white px-2 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">{{ $separator }}</span>
            </div>
        </div>

        {{-- Plain links and forms: the browser has to follow the redirect to the provider. --}}
        <div class="mt-4 grid gap-2">
            @foreach ($providers as $provider)
                @if (($provider['method'] ?? 'get') === 'post')
                    <form method="POST" action="{{ $provider['url'] }}" class="grid">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-900 hover:bg-zinc-50 focus:ring-2 focus:ring-zinc-900/20 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800"
                        >
                            {{ $provider['label'] }}
                        </button>
                    </form>
                @else
                    <a
                        href="{{ $provider['url'] }}"
                        class="inline-flex items-center justify-center rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-900 hover:bg-zinc-50 focus:ring-2 focus:ring-zinc-900/20 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800"
                    >
                        {{ $provider['label'] }}
                    </a>
                @endif
            @endforeach
        </div>
    </div>
@endif
