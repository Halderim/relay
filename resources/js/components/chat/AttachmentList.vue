<script setup lang="ts">
import { Download, FileText } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ImagePreview from '@/components/chat/ImagePreview.vue';
import { useTranslations } from '@/composables/useTranslations';
import { formatSize, isPlainClick } from '@/lib/attachments';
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

/** Download a file whose URL may have expired since the page loaded. */
async function download(
    event: MouseEvent,
    attachment: Attachment,
): Promise<void> {
    if (!expired(attachment)) {
        return;
    }

    event.preventDefault();
    await refresh();
    const fresh = current.value.find((a) => a.id === attachment.id);

    if (fresh) {
        const link = document.createElement('a');
        link.href = fresh.url;
        link.download = fresh.name;
        link.click();
    }
}

/** The image shown in the preview, as an index into images. */
const preview = ref<number | null>(null);

/**
 * Show an image in the preview. Modified and middle clicks still open it in
 * a new tab, as a plain link.
 */
async function show(event: MouseEvent, index: number): Promise<void> {
    if (!isPlainClick(event)) {
        return;
    }

    event.preventDefault();

    if (expired(images.value[index])) {
        await refresh();
    }

    preview.value = index;
}

/**
 * A thumbnail's box at most 20rem wide and high, sized before the image has
 * loaded. With only an aspect ratio, an image that hasn't loaded yet is 0px
 * high, so a conversation scrolled to its newest Message ended up above it
 * (at the top, with many images) once they loaded.
 */
function thumbnailStyle(image: Attachment): Record<string, string> {
    if (!image.width || !image.height) {
        return {};
    }

    return {
        aspectRatio: `${image.width} / ${image.height}`,
        width: `${Math.min(1, image.width / image.height) * 20}rem`,
    };
}

const failed = new Set<string>();

/**
 * A thumbnail, or an image in the preview, whose URL expired: refresh once
 * per Attachment and size.
 */
function onImageError(attachment: Attachment, size = 'thumbnail'): void {
    const key = `${attachment.id}:${size}`;

    if (!failed.has(key)) {
        failed.add(key);
        void refresh();
    }
}
</script>

<template>
    <div v-if="current.length > 0" class="mt-1 flex flex-col gap-1.5">
        <div v-if="images.length > 0" class="flex flex-wrap gap-1.5">
            <a
                v-for="(image, index) in images"
                :key="image.id"
                :href="image.url"
                target="_blank"
                rel="noopener"
                aria-haspopup="dialog"
                class="block overflow-hidden rounded-md border bg-muted"
                @click="show($event, index)"
            >
                <img
                    :src="image.thumbnail_url ?? image.url"
                    :alt="image.name"
                    :width="image.width ?? undefined"
                    :height="image.height ?? undefined"
                    :style="thumbnailStyle(image)"
                    loading="lazy"
                    class="block h-auto max-h-80 max-w-full object-contain sm:max-w-80"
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
            @click="download($event, file)"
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
        <ImagePreview
            v-model:index="preview"
            :images="images"
            @download="download"
            @error="onImageError($event, 'full')"
        />
    </div>
</template>
