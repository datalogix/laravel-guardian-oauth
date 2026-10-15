<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import Alert from './components/Alert.vue'
import SignedInLayout from './components/SignedInLayout.vue'
import type { OAuthConnection } from './components/oauth'
import type { PageErrors } from './components/types'
import { useTranslator } from './components/translate'

const t = useTranslator()

defineProps<{
    connections: OAuthConnection[]
    status: string | null
}>()

const page = usePage<{ errors: PageErrors }>()
const providerError = computed(() => page.props.errors?.oauth)
const busy = ref(false)

function unlink(connection: OAuthConnection) {
    if (window.confirm(t('Unlink your :provider account?', { provider: connection.label }))) {
        router.delete(connection.unlinkUrl, {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        })
    }
}
</script>

<template>
    <SignedInLayout
        :title="t('Connected accounts')"
        :description="t('Link the accounts you use to sign in, or remove them.')"
        :status="status"
        wide
    >
        <Alert v-if="providerError" variant="error">{{ providerError }}</Alert>

        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            <li v-for="connection in connections" :key="connection.provider" class="flex items-center justify-between gap-4 py-3 text-sm">
                <div>
                    <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ connection.label }}</p>
                    <p class="text-zinc-600 dark:text-zinc-400">
                        {{ connection.linked ? (connection.email ?? t('Linked')) : t('Not linked') }}
                    </p>
                </div>

                <button
                    v-if="connection.linked"
                    type="button"
                    :disabled="busy"
                    class="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                    @click="unlink(connection)"
                >
                    {{ t('Unlink') }}
                </button>
                <a
                    v-else
                    :href="connection.linkUrl"
                    class="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                >
                    {{ t('Link account') }}
                </a>
            </li>
        </ul>
    </SignedInLayout>
</template>
