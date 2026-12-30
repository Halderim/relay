<script setup lang="ts">
import { ChevronLeft, ChevronRight, Download } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslations } from '@/composables/useTranslations';
import { formatSize, stepImage } from '@/lib/attachments';
import type { Attachment } from '@/types';

/**
 * A Message's images, one at a time, in a modal. The arrow keys and the
 * buttons at the sides step through them.
 */
const props = defineProps<{ images: Attachment[] }>();

/** The image shown, as an index into images; null while closed. */
const index = defineModel<number | null>('index', { required: true });

const emit = defineEmits<{
    download: [event: MouseEvent, image: Attachment];
    error: [image: Attachment];
}>();

const { t } = useTranslations();

const image = computed(() =>
    index.value === null ? null : (props.images[index.value] ?? null),
);

// Keeps the last image while the modal fades out, so it doesn't empty first.
const shown = ref<Attachment | null>(null);
watch(image, (value) => {
    if (value) {
        shown.value = value;
    }
});

const open = computed({
    get: () => image.value !== null,
    set: (value: boolean) => {
        if (!value) {
            index.value = null;
        }
    },
});

const position = computed(() => index.value ?? 0);
const isFirst = computed(() => position.value === 0);
const isLast = computed(() => position.value === props.images.length - 1);

function step(delta: number): void {
    if (index.value !== null) {
        index.value = stepImage(index.value, delta, props.images.length);
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'ArrowLeft') {
        event.preventDefault();
        step(-1);
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        step(1);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex max-h-[calc(100dvh-2rem)] flex-col gap-3 p-3 sm:max-w-[min(72rem,calc(100%-2rem))] sm:p-4"
            @keydown="onKeydown"
        >
            <template v-if="shown">
                <div class="min-w-0 pr-8">
                    <DialogTitle class="truncate text-sm font-medium">
                        {{ shown.name }}
                    </DialogTitle>
                    <DialogDescription class="text-xs">
                        {{ formatSize(shown.size) }}
                        <template v-if="images.length > 1">
                            ·
                            {{
                                t('chat.image_position', {
                                    current: position + 1,
                                    total: images.length,
                                })
                            }}
                        </template>
                    </DialogDescription>
                </div>

                <div
                    class="relative flex min-h-0 flex-1 items-center justify-center"
                >
                    <img
                        :key="shown.id"
                        :src="shown.url"
                        :alt="shown.name"
                        :width="shown.width ?? undefined"
                        :height="shown.height ?? undefined"
                        :style="{
                            aspectRatio: `${shown.width} / ${shown.height}`,
                        }"
                        class="block h-auto max-h-[calc(100dvh-9rem)] w-auto max-w-full rounded-md bg-muted object-contain"
                        @error="emit('error', shown)"
                    />

                    <template v-if="images.length > 1">
                        <Button
                            variant="secondary"
                            size="icon"
                            class="absolute top-1/2 left-2 -translate-y-1/2 rounded-full opacity-80 shadow hover:opacity-100"
                            :disabled="isFirst"
                            :aria-label="t('chat.image_previous')"
                            @click="step(-1)"
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="secondary"
                            size="icon"
                            class="absolute top-1/2 right-2 -translate-y-1/2 rounded-full opacity-80 shadow hover:opacity-100"
                            :disabled="isLast"
                            :aria-label="t('chat.image_next')"
                            @click="step(1)"
                        >
                            <ChevronRight />
                        </Button>
                    </template>
                </div>

                <div class="flex justify-end">
                    <Button
                        as="a"
                        variant="outline"
                        size="sm"
                        :href="shown.url"
                        :download="shown.name"
                        :aria-label="t('chat.download', { name: shown.name })"
                        @click="emit('download', $event, shown)"
                    >
                        <Download />
                        {{ t('chat.download_short') }}
                    </Button>
                </div>
            </template>
        </DialogContent>
    </Dialog>
</template>
