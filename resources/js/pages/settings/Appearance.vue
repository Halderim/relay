<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/appearance';
import { useTranslations } from '@/composables/useTranslations';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'account.breadcrumbs.appearance',
                href: edit(),
            },
        ],
    },
});

const { t } = useTranslations();
</script>

<template>
    <Head :title="t('account.appearance.title')" />

    <h1 class="sr-only">{{ t('account.appearance.title') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('account.appearance.title')"
            :description="t('account.appearance.description')"
        />
        <AppearanceTabs />
    </div>
</template>
