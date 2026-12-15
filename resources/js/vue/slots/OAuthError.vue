<script setup lang="ts">
import { usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import Alert from "../components/Alert.vue";

const page = usePage();
const error = computed(() => page.props.errors?.oauth);
</script>

<template>
    <Alert v-if="error" variant="danger">{{ error }}</Alert>
</template>
