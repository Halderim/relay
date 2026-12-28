<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOut, Settings, UserPlus } from '@lucide/vue';
import InviteController from '@/actions/App/Http/Controllers/Joining/InviteController';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import MemberInfo from '@/components/MemberInfo.vue';
import { useTranslations } from '@/composables/useTranslations';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { Member } from '@/types';

type Props = {
    member: Member;
};

const handleLogout = () => {
    router.flushAll();
};

defineProps<Props>();

const page = usePage();
const { t } = useTranslations();
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <MemberInfo :member="member" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="block w-full cursor-pointer" :href="edit()" prefetch>
                <Settings class="mr-2 h-4 w-4" />
                {{ t('chat.nav.settings') }}
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem
            v-if="page.props.sidebar?.canCreateInvites"
            :as-child="true"
        >
            <Link
                class="block w-full cursor-pointer"
                :href="InviteController.index()"
            >
                <UserPlus class="mr-2 h-4 w-4" />
                {{ t('joining.invites') }}
            </Link>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link
            class="block w-full cursor-pointer"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            {{ t('chat.nav.log_out') }}
        </Link>
    </DropdownMenuItem>
</template>
