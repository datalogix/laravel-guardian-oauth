@php($field = $identifierKey->field())
<tk:page.auth.oauth-complete-registration
    identifier:name="login"
    :identifier="$identifierKey->value"
    :identifier:label="$field['label']"
    :identifier:placeholder="$field['placeholder']"
    :identifier:autocomplete="$field['autocomplete']"
    :identifier:mask="$field['mask']"
    :$provider
    :$email
    submit:label="Complete registration"
/>
