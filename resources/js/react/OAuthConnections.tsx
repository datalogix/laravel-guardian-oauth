import { router, usePage } from '@inertiajs/react'
import { useState } from 'react'
import Alert from './components/Alert'
import SignedInLayout from './components/SignedInLayout'
import type { OAuthConnection } from './components/oauth'
import type { PageErrors } from './components/types'
import { useTranslator } from './components/translate'

interface Props {
    connections: OAuthConnection[]
    status: string | null
}

export default function OAuthConnections({ connections, status }: Props) {
    const t = useTranslator()

    const providerError = usePage<{ errors: PageErrors }>().props.errors?.oauth
    const [busy, setBusy] = useState(false)

    function unlink(connection: OAuthConnection) {
        if (window.confirm(t('Unlink your :provider account?', { provider: connection.label }))) {
            router.delete(connection.unlinkUrl, {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            })
        }
    }

    return (
        <SignedInLayout
            title={t('Connected accounts')}
            description={t('Link the accounts you use to sign in, or remove them.')}
            status={status}
            wide
        >
            {providerError && <Alert variant="error">{providerError}</Alert>}

            <ul className="divide-y divide-zinc-200 dark:divide-zinc-700">
                {connections.map((connection) => (
                    <li key={connection.provider} className="flex items-center justify-between gap-4 py-3 text-sm">
                        <div>
                            <p className="font-medium text-zinc-900 dark:text-zinc-100">{connection.label}</p>
                            <p className="text-zinc-600 dark:text-zinc-400">
                                {connection.linked ? (connection.email ?? t('Linked')) : t('Not linked')}
                            </p>
                        </div>

                        {connection.linked ? (
                            <button
                                type="button"
                                disabled={busy}
                                className="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                                onClick={() => unlink(connection)}
                            >
                                {t('Unlink')}
                            </button>
                        ) : (
                            <a
                                href={connection.linkUrl}
                                className="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                            >
                                {t('Link account')}
                            </a>
                        )}
                    </li>
                ))}
            </ul>
        </SignedInLayout>
    )
}
