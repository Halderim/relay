<script setup lang="ts">
import { computed } from 'vue';
import MemberAvatar from '@/components/chat/MemberAvatar.vue';
import type { PresenceStatus } from '@/composables/usePresence';
import { usePresence } from '@/composables/usePresence';
import { useTranslations } from '@/composables/useTranslations';

type ListedMember = {
    id: number;
    username: string;
    display_name: string;
    avatar?: string | null;
};

const props = defineProps<{ members: ListedMember[] }>();

const { t } = useTranslations();
const { status } = usePresence();

const order: PresenceStatus[] = ['online', 'idle', 'offline'];

const groups = computed(() =>
    order
        .map((key) => ({
            key,
            members: props.members.filter(
                (member) => status(member.id) === key,
            ),
        }))
        .filter((group) => group.members.length > 0),
);

const dot: Record<PresenceStatus, string> = {
    online: 'bg-emerald-500',
    idle: 'bg-amber-400',
    offline: 'bg-muted-foreground/40',
};
</script>

<template>
    <aside
        class="sticky top-0 hidden max-h-svh w-60 shrink-0 self-start overflow-y-auto border-l px-3 py-4 lg:block"
        :aria-label="t('chat.members')"
    >
        <section v-for="group in groups" :key="group.key" class="mb-4">
            <h2
                class="mb-1 px-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ t(`chat.status_${group.key}`) }} — {{ group.members.length }}
            </h2>
            <ul>
                <li
                    v-for="member in group.members"
                    :key="member.id"
                    class="flex items-center gap-2 rounded px-1 py-1 text-sm"
                    :class="{ 'opacity-60': group.key === 'offline' }"
                    :title="`@${member.username}`"
                >
                    <span class="relative">
                        <MemberAvatar :member="member" size="sm" />
                        <span
                            class="absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full ring-2 ring-background"
                            :class="dot[group.key]"
                            role="img"
                            :aria-label="t(`chat.status_${group.key}`)"
                        />
                    </span>
                    <span class="truncate">{{ member.display_name }}</span>
                </li>
            </ul>
        </section>
    </aside>
</template>
