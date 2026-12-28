<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { MessagesSquare } from '@lucide/vue';
import { computed } from 'vue';
import { useTranslations } from '@/composables/useTranslations';

const page = usePage();
const { t } = useTranslations();

const canManageChannels = computed(
    () => page.props.sidebar?.canManageChannels ?? false,
);
</script>

<template>
    <Head :title="t('chat.channels')" />

    <div
        class="flex flex-1 flex-col items-center justify-center gap-2 p-8 text-center"
    >
        <MessagesSquare class="size-10 text-muted-foreground" />
        <h1 class="text-lg font-semibold">{{ t('chat.no_channels') }}</h1>
        <p class="text-sm text-muted-foreground">
            {{
                canManageChannels
                    ? t('chat.no_channels_owner')
                    : t('chat.no_channels_member')
            }}
        </p>
    </div>
</template>
