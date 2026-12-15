import { router, usePage } from "@inertiajs/react";
import { useState } from "react";
import Alert from "./components/Alert";
import AuthenticatedLayout from "./components/AuthenticatedLayout";
import type { OAuthConnection } from "./components/oauth";
import { useTranslator } from "./components/useTranslator";

interface Props {
    connections: OAuthConnection[];
    status: string | null;
}

export default function OAuthConnections({ connections, status }: Props) {
    const t = useTranslator();

    const providerError = usePage().props.errors?.oauth;
    const [busy, setBusy] = useState(false);

    function link(connection: OAuthConnection) {
        router.post(
            connection.linkUrl,
            {},
            {
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    }

    function unlink(connection: OAuthConnection) {
        if (
            window.confirm(
                t("Unlink your :provider account?", {
                    provider: connection.label,
                }),
            )
        ) {
            router.delete(connection.unlinkUrl, {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            });
        }
    }

    return (
        <AuthenticatedLayout
            title={t("Connected accounts")}
            description={t(
                "Link the accounts you use to log in, or remove them.",
            )}
            status={status}
            wide
        >
            {providerError && <Alert variant="danger">{providerError}</Alert>}

            <ul className="divide-y divide-zinc-200 dark:divide-zinc-700">
                {connections.map((connection) => (
                    <li
                        key={connection.provider}
                        className="flex items-center justify-between gap-4 py-3 text-sm"
                    >
                        <div>
                            <p className="font-medium text-zinc-900 dark:text-zinc-100">
                                {connection.label}
                            </p>
                            <p className="text-zinc-600 dark:text-zinc-400">
                                {connection.linked
                                    ? (connection.email ?? t("Linked"))
                                    : t("Not linked")}
                            </p>
                        </div>

                        {connection.linked ? (
                            <button
                                type="button"
                                disabled={busy}
                                className="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                                onClick={() => unlink(connection)}
                            >
                                {t("Unlink")}
                            </button>
                        ) : (
                            <button
                                type="button"
                                disabled={busy}
                                className="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-zinc-100"
                                onClick={() => link(connection)}
                            >
                                {t("Link account")}
                            </button>
                        )}
                    </li>
                ))}
            </ul>
        </AuthenticatedLayout>
    );
}
