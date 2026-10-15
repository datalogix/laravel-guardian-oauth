<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import Alert from './components/Alert.vue'
import AuthLayout from './components/AuthLayout.vue'
import Button from './components/Button.vue'
import Field from './components/Field.vue'
import type { IdentifierField, PageErrors } from './components/types'
import { useTranslator } from './components/translate'

const t = useTranslator()

const props = defineProps<{
    identifier: IdentifierField
    provider: string | null
    email: string | null
    status: string | null
    endpoints: { submit: string }
}>()

const form = useForm({ login: '' })
// Of the account, not the login typed: taken meanwhile, or the registration expired.
const page = usePage<{ errors: PageErrors }>()
const accountError = computed(() => page.props.errors?.oauth)

function submit() {
    form.post(props.endpoints.submit)
}
</script>

<template>
    <AuthLayout
        :title="t('Complete your registration')"
        :description="
            t('Signed in with :provider as :email. We just need a bit more information to finish creating your account.', {
                provider: provider ?? '',
                email: email ?? '',
            })
        "
        :status="status"
    >
        <Alert v-if="accountError" variant="error">{{ accountError }}</Alert>

        <form class="space-y-4" @submit.prevent="submit">
            <Field
                v-model="form.login"
                name="login"
                :label="identifier.label"
                :type="identifier.type"
                :autocomplete="identifier.autocomplete"
                :inputmode="identifier.inputmode"
                :placeholder="identifier.placeholder"
                :error="form.errors.login"
                autofocus
            />

            <Button type="submit" full :processing="form.processing">{{ t('Complete registration') }}</Button>
        </form>
    </AuthLayout>
</template>
