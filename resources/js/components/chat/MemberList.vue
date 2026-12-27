<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Ban, Clock, MoreHorizontal, UserX } from '@lucide/vue';
import { computed, ref } from 'vue';
import MemberAvatar from '@/components/chat/MemberAvatar.vue';
import ModerateMemberDialog from '@/components/chat/ModerateMemberDialog.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useBlocked } from '@/composables/useBlocked';
import { block, unblock } from '@/routes/members';
import type { PresenceStatus } from '@/composables/usePresence';
import { usePresence } from '@/composables/usePresence';
import { useTranslations } from '@/composables/useTranslations';

import type { ListedMember, ModerationRights } from '@/types';

const props = withDefaults(
    defineProps<{
        members: ListedMember[];
        moderation: ModerationRights;
        /** aside: the column beside the Messages on wide screens; drawer: inside a Sheet on narrow ones. */
        variant?: 'aside' | 'drawer';
    }>(),
    { variant: 'aside' },
);

const page = usePage();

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

/** Members ranked below the reader, other than themselves, can be moderated. */
function moderatable(member: ListedMember): boolean {
    return (
        (props.moderation.canTimeout || props.moderation.canBan) &&
        member.id !== page.props.auth.member.id &&
        member.rank < props.moderation.rank
    );
}

const { isBlocked } = useBlocked();

function toggleBlock(member: ListedMember): void {
    const route = isBlocked(member.id) ? unblock(member.id) : block(member.id);
    router.visit(route.url, { method: route.method, preserveScroll: true });
}

const target = ref<ListedMember | null>(null);
const action = ref<'timeout' | 'ban'>('timeout');
const dialogOpen = ref(false);

function moderate(member: ListedMember, chosen: 'timeout' | 'ban'): void {
    target.value = member;
    action.value = chosen;
    dialogOpen.value = true;
}

const dot: Record<PresenceStatus, string> = {
    online: 'bg-emerald-500',
    idle: 'bg-amber-400',
    offline: 'bg-muted-foreground/40',
};
</script>

<template>
    <aside
        :class="
            variant === 'aside'
                ? 'sticky top-0 hidden max-h-svh w-60 shrink-0 self-start overflow-y-auto border-l px-3 py-4 lg:block'
                : 'overflow-y-auto px-3 py-4'
        "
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
                    class="group flex items-center gap-2 rounded px-1 py-1 text-sm hover:bg-muted/60"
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
                    <span class="flex-1 truncate">{{
                        member.display_name
                    }}</span>
                    <DropdownMenu
                        v-if="member.id !== page.props.auth.member.id"
                    >
                        <DropdownMenuTrigger
                            class="text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-foreground focus-visible:opacity-100 data-[state=open]:opacity-100"
                            :title="t('chat.member_actions')"
                        >
                            <MoreHorizontal class="size-4" />
                            <span class="sr-only">{{
                                t('chat.member_actions')
                            }}</span>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem @select="toggleBlock(member)">
                                <UserX />
                                {{
                                    isBlocked(member.id)
                                        ? t('blocking.unblock')
                                        : t('blocking.block')
                                }}
                            </DropdownMenuItem>
                            <DropdownMenuSeparator v-if="moderatable(member)" />
                            <DropdownMenuItem
                                v-if="
                                    moderatable(member) && moderation.canTimeout
                                "
                                @select="moderate(member, 'timeout')"
                            >
                                <Clock /> {{ t('moderation.timeout_member') }}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="moderatable(member) && moderation.canBan"
                                variant="destructive"
                                @select="moderate(member, 'ban')"
                            >
                                <Ban /> {{ t('moderation.ban_member') }}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </li>
            </ul>
        </section>
        <ModerateMemberDialog
            v-model:open="dialogOpen"
            :member="target"
            :action="action"
        />
    </aside>
</template>
