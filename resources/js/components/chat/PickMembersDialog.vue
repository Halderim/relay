<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import MemberAvatar from '@/components/chat/MemberAvatar.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTranslations } from '@/composables/useTranslations';
import { search as searchMembers } from '@/routes/members';
import type { RouteDefinition } from '@/wayfinder';

/**
 * Pick Members by searching their names, then send their ids as member_ids:
 * to start a Direct Conversation or to add people to one.
 */
const props = defineProps<{
    title: string;
    description: string;
    submitLabel: string;
    action: RouteDefinition<'post'>;
    /** How many may be picked at most. */
    max: number;
    /** Already in the conversation, so not offered. */
    exclude?: number[];
}>();

type Candidate = {
    id: number;
    username: string;
    display_name: string;
    avatar?: string | null;
};

const { t } = useTranslations();
const open = ref(false);
const query = ref('');
const results = ref<Candidate[]>([]);
const picked = ref<Candidate[]>([]);
const error = ref<string | undefined>();
const processing = ref(false);

const offered = computed(() =>
    results.value.filter((m) => !(props.exclude ?? []).includes(m.id)),
);
const full = computed(() => picked.value.length >= props.max);

let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;

async function search(): Promise<void> {
    const request = ++latest;
    const response = await fetch(
        searchMembers({ query: { q: query.value } }).url,
        {
            headers: { Accept: 'application/json' },
        },
    ).catch(() => null);

    // An older, slower answer must not replace a newer one.
    if (request === latest && response?.ok) {
        results.value = (
            (await response.json()) as { members: Candidate[] }
        ).members;
    }
}

watch(query, () => {
    clearTimeout(timer);
    timer = setTimeout(search, 200);
});

watch(open, (isOpen) => {
    if (isOpen) {
        query.value = '';
        picked.value = [];
        error.value = undefined;
        void search();
    }
});

function toggle(member: Candidate): void {
    if (picked.value.some((m) => m.id === member.id)) {
        picked.value = picked.value.filter((m) => m.id !== member.id);
    } else if (!full.value) {
        picked.value = [...picked.value, member];
    }
}

function submit(): void {
    router.post(
        props.action.url,
        { member_ids: picked.value.map((m) => m.id) },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onSuccess: () => (open.value = false),
            onError: (errors) =>
                (error.value =
                    errors.member_ids ?? Object.values(errors).find(Boolean)),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <slot />
        </DialogTrigger>
        <DialogContent>
            <form class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription>{{ description }}</DialogDescription>
                </DialogHeader>

                <ul v-if="picked.length > 0" class="flex flex-wrap gap-1">
                    <li
                        v-for="member in picked"
                        :key="member.id"
                        class="flex items-center gap-1 rounded-full bg-muted py-0.5 pr-1 pl-2 text-xs"
                    >
                        {{ member.display_name }}
                        <button
                            type="button"
                            class="rounded-full p-0.5 hover:bg-background"
                            :aria-label="t('chat.remove')"
                            @click="toggle(member)"
                        >
                            <X class="size-3" />
                        </button>
                    </li>
                </ul>

                <div class="relative">
                    <Search
                        class="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="query"
                        class="pl-8"
                        :placeholder="t('chat.direct_search')"
                        :aria-label="t('chat.direct_search')"
                        autocomplete="off"
                    />
                </div>

                <ul
                    class="max-h-64 space-y-0.5 overflow-y-auto"
                    role="listbox"
                    aria-multiselectable="true"
                >
                    <li v-for="member in offered" :key="member.id">
                        <button
                            type="button"
                            role="option"
                            class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-muted disabled:opacity-50"
                            :aria-selected="
                                picked.some((m) => m.id === member.id)
                            "
                            :disabled="
                                full && !picked.some((m) => m.id === member.id)
                            "
                            @click="toggle(member)"
                        >
                            <MemberAvatar :member="member" size="sm" />
                            <span class="flex-1 truncate">
                                {{ member.display_name }}
                                <span class="text-muted-foreground"
                                    >@{{ member.username }}</span
                                >
                            </span>
                            <Check
                                v-if="picked.some((m) => m.id === member.id)"
                                class="size-4"
                            />
                        </button>
                    </li>
                    <li
                        v-if="offered.length === 0"
                        class="px-2 py-3 text-center text-sm text-muted-foreground"
                    >
                        {{ t('chat.direct_no_results') }}
                    </li>
                </ul>

                <InputError :message="error" />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">
                            {{ t('chat.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :disabled="processing || picked.length === 0"
                    >
                        {{ submitLabel }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
