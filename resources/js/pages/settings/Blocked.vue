<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import MemberAvatar from '@/components/chat/MemberAvatar.vue';
import { Button } from '@/components/ui/button';
import { useTranslations } from '@/composables/useTranslations';
import { index } from '@/routes/blocked';
import { unblock } from '@/routes/members';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'account.breadcrumbs.blocked', href: index() }],
    },
});

defineProps<{
    blocked: {
        id: number;
        username: string;
        display_name: string;
        avatar?: string | null;
    }[];
}>();

const { t } = useTranslations();

function unblockMember(id: number): void {
    const route = unblock(id);
    router.visit(route.url, { method: route.method, preserveScroll: true });
}
</script>

<template>
    <Head :title="t('blocking.title')" />

    <h1 class="sr-only">{{ t('blocking.title') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('blocking.title')"
            :description="t('blocking.description')"
        />

        <ul v-if="blocked.length > 0" class="divide-y rounded-md border">
            <li
                v-for="member in blocked"
                :key="member.id"
                class="flex items-center gap-3 px-3 py-2"
            >
                <MemberAvatar :member="member" size="sm" />
                <span class="flex-1 truncate text-sm">
                    {{ member.display_name }}
                    <span class="text-muted-foreground"
                        >@{{ member.username }}</span
                    >
                </span>
                <Button
                    variant="secondary"
                    size="sm"
                    @click="unblockMember(member.id)"
                >
                    {{ t('blocking.unblock') }}
                </Button>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('blocking.none') }}
        </p>
    </div>
</template>
