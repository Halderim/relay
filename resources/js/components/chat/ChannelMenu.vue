<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, MoreHorizontal, Settings } from '@lucide/vue';
import ChannelController from '@/actions/App/Http/Controllers/Chat/ChannelController';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarMenuAction } from '@/components/ui/sidebar';
import { useTranslations } from '@/composables/useTranslations';
import type { SidebarChannel } from '@/types';

const props = defineProps<{
    channel: SidebarChannel;
}>();

const { t } = useTranslations();

function move(direction: 'up' | 'down'): void {
    router.post(
        ChannelController.move(props.channel.id),
        { direction },
        { preserveScroll: true },
    );
}
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <SidebarMenuAction show-on-hover :title="t('chat.channel_actions')">
                <MoreHorizontal />
                <span class="sr-only">{{ t('chat.channel_actions') }}</span>
            </SidebarMenuAction>
        </DropdownMenuTrigger>
        <DropdownMenuContent side="right" align="start">
            <DropdownMenuItem as-child>
                <Link :href="ChannelController.settings(channel.id)">
                    <Settings /> {{ t('chat.channel_settings') }}
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem @select="move('up')">
                <ArrowUp /> {{ t('chat.move_up') }}
            </DropdownMenuItem>
            <DropdownMenuItem @select="move('down')">
                <ArrowDown /> {{ t('chat.move_down') }}
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
