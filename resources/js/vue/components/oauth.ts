export interface OAuthProvider {
    name: string;
    driver: string;
    label: string;
    url: string;
    /** Absent on a link, like the buttons to log in. */
    method?: "post";
}

export interface OAuthConnection {
    provider: string;
    driver: string;
    label: string;
    linked: boolean;
    email: string | null;
    linkUrl: string;
    unlinkUrl: string;
}
