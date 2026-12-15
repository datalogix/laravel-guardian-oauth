import { useForm, usePage } from "@inertiajs/react";
import type { FormEvent } from "react";
import Alert from "./components/Alert";
import AuthLayout from "./components/AuthLayout";
import Button from "./components/Button";
import GuardianSlot from "./components/GuardianSlot";
import {
    RegisterFormContext,
    type RegisterFormData,
} from "./components/registerForm";
import IdentifierField from "./components/IdentifierField";
import type { IdentifierField as IdentifierFieldMetadata } from "./components/types";
import { useTranslator } from "./components/useTranslator";

interface Props {
    identifierField: IdentifierFieldMetadata;
    provider: string | null;
    email: string | null;
    asksIdentifier: boolean;
    fields: RegisterFormData["fields"];
    status: string | null;
    endpoints: { submit: string };
}

export default function OAuthCompleteRegistration({
    identifierField,
    provider,
    email,
    asksIdentifier,
    fields,
    status,
    endpoints,
}: Props) {
    const t = useTranslator();

    // The form of the registration, for the inputs of its fields: only the identifier and the fields are sent.
    const form = useForm<RegisterFormData>({
        name: "",
        identifier: "",
        email: "",
        password: "",
        password_confirmation: "",
        fields,
    });
    const { data, setData, post, processing, errors, transform } = form;
    // Of the account, not the identifier typed: taken meanwhile, or the registration expired.
    const accountError = usePage().props.errors?.oauth;

    function submit(event: FormEvent) {
        event.preventDefault();
        transform(({ identifier, fields: values }) =>
            asksIdentifier
                ? { identifier, fields: values }
                : { fields: values },
        );
        post(endpoints.submit);
    }

    return (
        <AuthLayout
            title={t("Complete your registration")}
            description={t(
                "Logged in with :provider as :email. We just need a bit more information to finish creating your account.",
                {
                    provider: provider ?? "",
                    email: email ?? "",
                },
            )}
            status={status}
        >
            {accountError && <Alert variant="danger">{accountError}</Alert>}

            <form className="space-y-4" onSubmit={submit}>
                {asksIdentifier && (
                    <IdentifierField
                        field={identifierField}
                        value={data.identifier}
                        onChange={(value) => setData("identifier", value)}
                        error={errors.identifier}
                        autoFocus
                    />
                )}

                <RegisterFormContext value={form}>
                    <GuardianSlot place="register.fields" />
                </RegisterFormContext>

                <Button type="submit" full processing={processing}>
                    {t("Complete registration")}
                </Button>
            </form>
        </AuthLayout>
    );
}
