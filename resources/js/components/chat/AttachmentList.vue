<script setup lang="ts">
import { Download, FileText } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useTranslations } from '@/composables/useTranslations';
import { formatSize } from '@/lib/attachments';
import { conversationRoutes } from '@/lib/conversation';
import type { ConversationRef } from '@/lib/conversation';
import type { Attachment } from '@/types';

const props = defineProps<{
    conversation: ConversationRef;
    messageId: number;
    attachments: Attachment[];
}>();

const { t } = useTranslations();

// Signed URLs expire; a page left open longer fetches fresh ones when needed.
const current = ref<Attachment[]>(props.attachments);
watch(
    () => props.attachments,
    (attachments) => (current.value = attachments),
);

const images = computed(() => current.value.filter((a) => a.is_image));
const files = computed(() => current.value.filter((a) => !a.is_image));

let refreshing: Promise<void> | null = null;

function expired(attachment: Attachment): boolean {
    return Date.parse(attachment.expires_at) <= Date.now() + 5_000;
}

function refresh(): Promise<void> {
    refreshing ??= fetch(
        conversationRoutes(props.conversation).attachments(props.messageId).url,
        { headers: { Accept: 'application/json' } },
    )
        .then((response) => (response.ok ? response.json() : null))
        .then((body: { attachments: Attachment[] } | null) => {
            if (body) {
                current.value = body.attachments;
            }
        })
        .catch(() => {
            // The links stay as they are; the next attempt tries again.
        })
        .finally(() => (refreshing = null));

    return refreshing;
}

/** Open a link whose URL may have expired since the page loaded. */
async function open(event: MouseEvent, attachment: Attachment): Promise<void> {
    if (!expired(attachment)) {
        return;
    }

    event.preventDefault();
    await refresh();
    const fresh = current.value.find((a) => a.id === attachment.id);

    if (fresh) {
        window.open(fresh.url, '_blank', 'noopener');
    }
}

const failed = new Set<number>();

/** A thumbnail or image whose URL expired: refresh once per Attachment. */
function onImageError(attachment: Attachment): void {
    if (!failed.has(attachment.id)) {
        failed.add(attachment.id);
        void refresh();
    }
}
</script>

<template>
    <div v-if="current.length > 0" class="mt-1 flex flex-col gap-1.5">
        <div v-if="images.length > 0" class="flex flex-wrap gap-1.5">
            <a
                v-for="image in images"
                :key="image.id"
                :href="image.url"
                target="_blank"
                rel="noopener"
                class="block overflow-hidden rounded-md border bg-muted"
                @click="open($event, image)"
            >
                <img
                    :src="image.thumbnail_url ?? image.url"
                    :alt="image.name"
                    :width="image.width ?? undefined"
                    :height="image.height ?? undefined"
                    :style="{
                        aspectRatio: `${image.width} / ${image.height}`,
                    }"
                    loading="lazy"
                    class="block h-auto max-h-80 w-auto max-w-full object-contain sm:max-w-80"
                    @error="onImageError(image)"
                />
            </a>
        </div>
        <a
            v-for="file in files"
            :key="file.id"
            :href="file.url"
            class="flex w-fit max-w-full items-center gap-3 rounded-md border bg-muted/40 px-3 py-2 text-sm hover:bg-muted"
            :aria-label="t('chat.download', { name: file.name })"
            @click="open($event, file)"
        >
            <FileText class="size-5 shrink-0 text-muted-foreground" />
            <span class="min-w-0">
                <span class="block truncate font-medium">{{ file.name }}</span>
                <span class="block text-xs text-muted-foreground">{{
                    formatSize(file.size)
                }}</span>
            </span>
            <Download class="ml-2 size-4 shrink-0 text-muted-foreground" />
        </a>
    </div>
</template>
