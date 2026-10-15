export interface OAuthProvider {
    name: string
    label: string
    url: string
}

export interface OAuthConnection {
    provider: string
    label: string
    linked: boolean
    email: string | null
    linkUrl: string
    unlinkUrl: string
}
