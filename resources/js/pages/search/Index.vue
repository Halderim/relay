<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref } from 'vue';
import MemberAvatar from '@/components/chat/MemberAvatar.vue';
import { Input } from '@/components/ui/input';
import { useTranslations } from '@/composables/useTranslations';
import type { ConversationRef } from '@/lib/conversation';
import { highlight } from '@/lib/search';
import { search } from '@/routes';

type Result = {
    id: number;
    excerpt: string;
    author: { id: number; display_name: string; avatar?: string | null } | null;
    created_at: string;
    conversation: ConversationRef & { name: string };
    url: string;
};

const props = defineProps<{
    query: string;
    /** Null until a query of at least two characters is given. */
    results: {
        items: Result[];
        nextPageUrl: string | null;
        previousPageUrl: string | null;
    } | null;
}>();

const { t, locale } = useTranslations();
const term = ref(props.query);

function submit(): void {
    router.get(search().url, { q: term.value }, { preserveState: true });
}
</script>

<template>
    <Head :title="t('search.title')" />

    <div class="mx-auto w-full max-w-3xl px-4 py-6">
        <form role="search" class="relative" @submit.prevent="submit">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="term"
                type="search"
                name="q"
                class="pl-9"
                maxlength="200"
                autofocus
                :placeholder="t('search.placeholder')"
                :aria-label="t('search.title')"
            />
        </form>

        <p
            v-if="results === null"
            class="py-10 text-center text-sm text-muted-foreground"
        >
            {{ t('search.hint') }}
        </p>
        <p
            v-else-if="results.items.length === 0"
            class="py-10 text-center text-sm text-muted-foreground"
        >
            {{ t('search.no_results', { query }) }}
        </p>

        <ol v-else class="mt-4 divide-y">
            <li v-for="result in results.items" :key="result.id">
                <Link
                    :href="result.url"
                    class="flex gap-3 rounded px-2 py-3 hover:bg-muted/50"
                >
                    <MemberAvatar :member="result.author" size="sm" />
                    <div class="min-w-0 flex-1">
                        <p class="flex items-baseline gap-2 text-xs">
                            <span class="font-semibold text-foreground">{{
                                result.author?.display_name ??
                                t('chat.deleted_member')
                            }}</span>
                            <span class="text-muted-foreground">{{
                                result.conversation.name
                            }}</span>
                            <time
                                class="ml-auto text-muted-foreground"
                                :datetime="result.created_at"
                            >
                                {{
                                    new Date(result.created_at).toLocaleString(
                                        locale(),
                                    )
                                }}
                            </time>
                        </p>
                        <p
                            class="mt-0.5 text-sm break-words whitespace-pre-line"
                        >
                            <template
                                v-for="(part, index) in highlight(
                                    result.excerpt,
                                    query,
                                )"
                                :key="index"
                            >
                                <mark
                                    v-if="part.match"
                                    class="rounded-sm bg-amber-300/60 text-inherit dark:bg-amber-500/40"
                                    >{{ part.text }}</mark
                                >
                                <template v-else>{{ part.text }}</template>
                            </template>
                        </p>
                    </div>
                </Link>
            </li>
        </ol>

        <nav
            v-if="results?.previousPageUrl || results?.nextPageUrl"
            class="mt-4 flex justify-between text-sm"
        >
            <Link
                v-if="results.previousPageUrl"
                :href="results.previousPageUrl"
                class="underline"
                preserve-state
                >{{ t('search.newer') }}</Link
            >
            <span v-else />
            <Link
                v-if="results.nextPageUrl"
                :href="results.nextPageUrl"
                class="underline"
                preserve-state
                >{{ t('search.older') }}</Link
            >
        </nav>
    </div>
</template>
