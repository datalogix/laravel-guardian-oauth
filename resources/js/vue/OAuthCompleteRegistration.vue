<script setup lang="ts">
import { useForm, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import Alert from "./components/Alert.vue";
import AuthLayout from "./components/AuthLayout.vue";
import Button from "./components/Button.vue";
import GuardianSlot from "./components/GuardianSlot.vue";
import IdentifierField from "./components/IdentifierField.vue";
import {
    RegisterFormProvider,
    type RegisterFormData,
} from "./components/registerForm";
import type { IdentifierField as IdentifierFieldMetadata } from "./components/types";
import { useTranslator } from "./components/useTranslator";

const t = useTranslator();

const props = defineProps<{
    identifierField: IdentifierFieldMetadata;
    provider: string | null;
    email: string | null;
    asksIdentifier: boolean;
    fields: RegisterFormData["fields"];
    status: string | null;
    endpoints: { submit: string };
}>();

// The form of the registration, for the inputs of its fields: only the identifier and the fields are sent.
const form = useForm<RegisterFormData>({
    name: "",
    identifier: "",
    email: "",
    password: "",
    password_confirmation: "",
    fields: props.fields,
});

// Of the account, not the identifier typed: taken meanwhile, or the registration expired.
const page = usePage();
const accountError = computed(() => page.props.errors?.oauth);

function submit() {
    form.transform(({ identifier, fields }) =>
        props.asksIdentifier ? { identifier, fields } : { fields },
    ).post(props.endpoints.submit);
}
</script>

<template>
    <AuthLayout
        :title="t('Complete your registration')"
        :description="
            t(
                'Logged in with :provider as :email. We just need a bit more information to finish creating your account.',
                {
                    provider: provider ?? '',
                    email: email ?? '',
                },
            )
        "
        :status="status"
    >
        <Alert v-if="accountError" variant="danger">{{ accountError }}</Alert>

        <form class="space-y-4" @submit.prevent="submit">
            <IdentifierField
                v-if="asksIdentifier"
                v-model="form.identifier"
                :field="identifierField"
                :error="form.errors.identifier"
                autofocus
            />

            <RegisterFormProvider :form="form">
                <GuardianSlot place="register.fields" />
            </RegisterFormProvider>

            <Button type="submit" full :processing="form.processing">{{
                t("Complete registration")
            }}</Button>
        </form>
    </AuthLayout>
</template>
