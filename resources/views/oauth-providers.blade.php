<tk:page.auth.oauth
    :items="array_column($providers, 'url', 'name')"
    :separator="$separator"
    label=":provider"
    error=""
/>
