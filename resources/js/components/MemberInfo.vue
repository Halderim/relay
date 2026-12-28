<script setup lang="ts">
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { Member } from '@/types';

type Props = {
    member: Member;
    showEmail?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    showEmail: false,
});

const { getInitials } = useInitials();

// Compute whether we should show the avatar image
const showAvatar = computed(
    () => props.member.avatar && props.member.avatar !== '',
);
</script>

<template>
    <Avatar class="h-8 w-8 overflow-hidden rounded-lg">
        <AvatarImage
            v-if="showAvatar"
            :src="member.avatar!"
            :alt="member.display_name"
        />
        <AvatarFallback class="rounded-lg text-black dark:text-white">
            {{ getInitials(member.display_name) }}
        </AvatarFallback>
    </Avatar>

    <div class="grid flex-1 text-left text-sm leading-tight">
        <span class="truncate font-medium">{{ member.display_name }}</span>
        <span v-if="showEmail" class="truncate text-xs text-muted-foreground">{{
            member.email
        }}</span>
    </div>
</template>
