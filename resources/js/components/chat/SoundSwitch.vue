<script setup lang="ts">
import { Volume2, VolumeX } from '@lucide/vue';
import { SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useSoundSwitch } from '@/composables/useMessageSound';
import { useTranslations } from '@/composables/useTranslations';

/** Turns the sound for new Messages on and off, for this browser. */
const { t } = useTranslations();
const { enabled, setEnabled } = useSoundSwitch();
</script>

<template>
    <SidebarMenuItem>
        <SidebarMenuButton
            class="text-muted-foreground"
            role="switch"
            :aria-checked="enabled"
            :aria-label="t('chat.sound')"
            :tooltip="enabled ? t('chat.sound_is_on') : t('chat.sound_is_off')"
            @click="setEnabled(!enabled)"
        >
            <Volume2 v-if="enabled" />
            <VolumeX v-else />
            <span>{{
                enabled ? t('chat.sound_is_on') : t('chat.sound_is_off')
            }}</span>
        </SidebarMenuButton>
    </SidebarMenuItem>
</template>
