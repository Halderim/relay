<script setup lang="ts">
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';

/**
 * A Member's avatar, or their initials without one. Null for the Deleted Member.
 */
withDefaults(
    defineProps<{
        member: { display_name: string; avatar?: string | null } | null;
        size?: 'sm' | 'md' | 'lg';
    }>(),
    { size: 'md' },
);

const { getInitials } = useInitials();

const sizes = {
    sm: 'size-6 text-[10px]',
    md: 'size-8 text-xs',
    lg: 'size-20 text-xl',
};
</script>

<template>
    <Avatar class="shrink-0 overflow-hidden rounded-full" :class="sizes[size]">
        <AvatarImage
            v-if="member?.avatar"
            :src="member.avatar"
            :alt="member.display_name"
        />
        <AvatarFallback class="rounded-full bg-muted text-muted-foreground">
            {{ member ? getInitials(member.display_name) : '?' }}
        </AvatarFallback>
    </Avatar>
</template>
