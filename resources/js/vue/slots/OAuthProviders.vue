<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import type { OAuthProvider } from "../components/oauth";
import { useTranslator } from "../components/useTranslator";

const t = useTranslator();
const page = usePage<{
    oauthProviders?: OAuthProvider[];
    guardianPage?: string;
}>();
const providers = computed(() => page.props.oauthProviders ?? []);
const label = computed(
    () =>
        ({
            register: t("Or register with"),
            "confirm-password": t("Or confirm with"),
        })[page.props.guardianPage ?? ""] ?? t("Or continue with"),
);
const busy = ref(false);

// The server answers with the location of the provider, which the browser then visits.
function post(provider: OAuthProvider) {
    router.post(
        provider.url,
        {},
        {
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
}
</script>

<template>
    <div v-if="providers.length > 0">
        <div class="relative">
            <div class="absolute inset-0 flex items-center" aria-hidden="true">
                <div
                    class="w-full border-t border-zinc-200 dark:border-zinc-700"
                />
            </div>
            <div class="relative flex justify-center text-xs uppercase">
                <span
                    class="bg-white px-2 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400"
                    >{{ label }}</span
                >
            </div>
        </div>

        <!-- Plain links, not Inertia visits: the browser has to follow the redirect to the provider. -->
        <div class="mt-4 grid gap-2">
            <template v-for="provider in providers" :key="provider.name">
                <button
                    v-if="provider.method === 'post'"
                    type="button"
                    :disabled="busy"
                    class="inline-flex items-center justify-center rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-900 hover:bg-zinc-50 focus:ring-2 focus:ring-zinc-900/20 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800"
                    @click="post(provider)"
                >
                    {{ provider.label }}
                </button>
                <a
                    v-else
                    :href="provider.url"
                    class="inline-flex items-center justify-center rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-900 hover:bg-zinc-50 focus:ring-2 focus:ring-zinc-900/20 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800"
                >
                    {{ provider.label }}
                </a>
            </template>
        </div>
    </div>
</template>
