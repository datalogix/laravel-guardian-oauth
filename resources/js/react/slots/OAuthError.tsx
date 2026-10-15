import { usePage } from '@inertiajs/react'
import Alert from '../components/Alert'
import type { PageErrors } from '../components/types'

export default function OAuthError() {
    const error = usePage<{ errors: PageErrors }>().props.errors?.oauth

    return error ? <Alert variant="error">{error}</Alert> : null
}
