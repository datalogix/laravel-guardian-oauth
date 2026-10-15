<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import Alert from '../components/Alert.vue'
import type { PageErrors } from '../components/types'

const page = usePage<{ errors: PageErrors }>()
const error = computed(() => page.props.errors?.oauth)
</script>

<template>
    <Alert v-if="error" variant="error">{{ error }}</Alert>
</template>
