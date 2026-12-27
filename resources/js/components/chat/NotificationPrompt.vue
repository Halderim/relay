<script setup lang="ts">
import { Bell } from '@lucide/vue';
import { ref } from 'vue';
import { SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useTranslations } from '@/composables/useTranslations';
import {
    notificationPermission,
    requestNotificationPermission,
} from '@/lib/notifications';

/**
 * Asks for notification permission from a click, as browsers require, and only
 * while the Member hasn't decided yet.
 */
const { t } = useTranslations();
const permission = ref(notificationPermission());

async function enable(): Promise<void> {
    permission.value = await requestNotificationPermission();
}
</script>

<template>
    <SidebarMenuItem v-if="permission === 'default'">
        <SidebarMenuButton
            class="text-muted-foreground"
            :tooltip="t('chat.enable_notifications')"
            @click="enable"
        >
            <Bell />
            <span>{{ t('chat.enable_notifications') }}</span>
        </SidebarMenuButton>
    </SidebarMenuItem>
</template>
