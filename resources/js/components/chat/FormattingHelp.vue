<script setup lang="ts">
import { computed } from 'vue';
import MessageBody from '@/components/chat/MessageBody.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useTranslations } from '@/composables/useTranslations';

/**
 * A button, given as the slot, that opens an overview of the formatting of
 * Messages: how each is written, and how it looks through the same renderer.
 */
const emit = defineEmits<{
    /** Closed; prevent the event to put the focus elsewhere than on the button. */
    closeFocus: [event: Event];
}>();

const { t } = useTranslations();

const examples = computed(() => {
    const name = (key: string) => t(`chat.formatting.${key}`);
    const [text, one, two, three] = ['text', 'one', 'two', 'three'].map(name);

    return [
        { name: name('bold'), body: `**${text}**` },
        { name: name('italic'), body: `*${text}*` },
        { name: name('strikethrough'), body: `~~${text}~~` },
        {
            name: name('spoiler'),
            body: `||${text}||`,
            note: name('spoiler_note'),
        },
        { name: name('link'), body: `[${text}](https://example.com)` },
        { name: name('code'), body: `\`${text}\`` },
        {
            name: name('code_block'),
            body: '```js\nlet a = "b";\n```',
            note: name('code_block_note'),
        },
        { name: name('quote'), body: `> ${text}` },
        {
            name: name('headings'),
            body: `# ${one}\n## ${two}\n### ${three}`,
        },
        { name: name('bullets'), body: `- ${one}\n- ${two}\n  - ${three}` },
        { name: name('numbers'), body: `1. ${one}\n2. ${two}\n3. ${three}` },
        {
            name: name('table'),
            body: `| A | B |\n| :- | -: |\n| ${one} | 1 |\n| ${two} | 2 |`,
            note: name('table_note'),
        },
        { name: name('rule'), body: '---' },
    ];
});
</script>

<template>
    <Dialog>
        <DialogTrigger as-child>
            <slot />
        </DialogTrigger>
        <DialogContent
            class="flex max-h-[calc(100dvh-2rem)] flex-col gap-3 p-4 sm:max-w-xl sm:p-6"
            @close-auto-focus="emit('closeFocus', $event)"
        >
            <DialogHeader class="pr-8 text-left">
                <DialogTitle>{{ t('chat.formatting.title') }}</DialogTitle>
                <DialogDescription>{{
                    t('chat.formatting.description')
                }}</DialogDescription>
            </DialogHeader>
            <!-- Focusable, so that the arrow keys scroll it. -->
            <ul
                class="-mx-1 min-h-0 divide-y overflow-y-auto px-1"
                tabindex="0"
                :aria-label="t('chat.formatting.title')"
            >
                <li v-for="{ name, body, note } in examples" :key="name">
                    <h3 class="pt-3 text-xs font-medium text-muted-foreground">
                        {{ name }}
                    </h3>
                    <div class="grid grid-cols-2 items-start gap-3 pt-1 pb-3">
                        <pre
                            class="font-mono text-xs leading-relaxed break-words whitespace-pre-wrap"
                            >{{ body }}</pre>
                        <MessageBody class="min-w-0" :body="body" />
                    </div>
                    <p v-if="note" class="-mt-1 pb-3 text-xs">{{ note }}</p>
                </li>
            </ul>
        </DialogContent>
    </Dialog>
</template>
