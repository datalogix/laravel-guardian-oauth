import { useForm, usePage } from '@inertiajs/react'
import type { FormEvent } from 'react'
import Alert from './components/Alert'
import AuthLayout from './components/AuthLayout'
import Button from './components/Button'
import Field from './components/Field'
import type { IdentifierField, PageErrors } from './components/types'
import { useTranslator } from './components/translate'

interface Props {
    identifier: IdentifierField
    provider: string | null
    email: string | null
    status: string | null
    endpoints: { submit: string }
}

export default function OAuthCompleteRegistration({ identifier, provider, email, status, endpoints }: Props) {
    const t = useTranslator()

    const { data, setData, post, processing, errors } = useForm({ login: '' })
    // Of the account, not the login typed: taken meanwhile, or the registration expired.
    const accountError = usePage<{ errors: PageErrors }>().props.errors?.oauth

    function submit(event: FormEvent) {
        event.preventDefault()
        post(endpoints.submit)
    }

    return (
        <AuthLayout
            title={t('Complete your registration')}
            description={t('Signed in with :provider as :email. We just need a bit more information to finish creating your account.', {
                provider: provider ?? '',
                email: email ?? '',
            })}
            status={status}
        >
            {accountError && <Alert variant="error">{accountError}</Alert>}

            <form className="space-y-4" onSubmit={submit}>
                <Field
                    name="login"
                    label={identifier.label}
                    type={identifier.type}
                    autoComplete={identifier.autocomplete}
                    inputMode={identifier.inputmode}
                    placeholder={identifier.placeholder}
                    value={data.login}
                    onChange={(value) => setData('login', value)}
                    error={errors.login}
                    autoFocus
                />

                <Button type="submit" full processing={processing}>
                    {t('Complete registration')}
                </Button>
            </form>
        </AuthLayout>
    )
}
