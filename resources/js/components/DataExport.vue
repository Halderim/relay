<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useTranslations } from '@/composables/useTranslations';
import { store } from '@/routes/exports';

export type DataExportState = {
    status: 'pending' | 'ready' | 'failed';
    /** A short-lived signed link, while the file is ready. */
    url: string | null;
    expires_at: string | null;
} | null;

defineProps<{
    dataExport: DataExportState;
    keepDays: number;
}>();

const { t, locale } = useTranslations();

function start(): void {
    router.post(store().url, {}, { preserveScroll: true });
}
</script>

<template>
    <div class="space-y-4">
        <Heading
            variant="small"
            :title="t('members.export.title')"
            :description="t('members.export.description', { days: keepDays })"
        />

        <p
            v-if="dataExport?.status === 'pending'"
            class="text-sm text-muted-foreground"
            role="status"
        >
            {{ t('members.export.pending') }}
        </p>
        <div
            v-else-if="dataExport?.status === 'ready' && dataExport.url"
            class="flex flex-wrap items-center gap-3 text-sm"
        >
            <span>{{
                t('members.export.ready', {
                    date: new Date(
                        dataExport.expires_at ?? '',
                    ).toLocaleDateString(locale()),
                })
            }}</span>
            <Button as-child size="sm">
                <a :href="dataExport.url" download>{{
                    t('members.export.download')
                }}</a>
            </Button>
        </div>
        <p
            v-else-if="dataExport?.status === 'failed'"
            class="text-sm text-destructive"
        >
            {{ t('members.export.failed') }}
        </p>

        <Button
            v-if="dataExport?.status !== 'pending'"
            variant="secondary"
            @click="start"
        >
            {{
                dataExport
                    ? t('members.export.again')
                    : t('members.export.start')
            }}
        </Button>
    </div>
</template>
