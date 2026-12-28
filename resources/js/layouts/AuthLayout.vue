<script setup lang="ts">
import { useTranslations } from '@/composables/useTranslations';
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

// Pages set title and description in defineOptions, outside setup, so they
// pass translation keys (or already translated text) and they are translated here.
const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();

const { t } = useTranslations();
</script>

<template>
    <AuthLayout
        :title="title && t(title)"
        :description="description && t(description)"
    >
        <slot />
    </AuthLayout>
</template>
