import { usePage } from "@inertiajs/react";
import Alert from "../components/Alert";

export default function OAuthError() {
    const error = usePage().props.errors?.oauth;

    return error ? <Alert variant="danger">{error}</Alert> : null;
}
