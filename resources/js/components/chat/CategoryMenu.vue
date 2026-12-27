<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    MoreHorizontal,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import CategoryController from '@/actions/App/Http/Controllers/Chat/CategoryController';
import CreateChannelDialog from '@/components/chat/CreateChannelDialog.vue';
import RenameCategoryDialog from '@/components/chat/RenameCategoryDialog.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarGroupAction } from '@/components/ui/sidebar';
import { useTranslations } from '@/composables/useTranslations';
import type { SidebarCategory } from '@/types';

const props = defineProps<{
    category: SidebarCategory;
}>();

const { t } = useTranslations();
const renaming = ref(false);
const creatingChannel = ref(false);

function move(direction: 'up' | 'down'): void {
    router.post(
        CategoryController.move(props.category.id),
        { direction },
        { preserveScroll: true },
    );
}

function destroy(): void {
    if (
        !window.confirm(
            t('chat.delete_category_confirm', {
                category: props.category.name,
            }),
        )
    ) {
        return;
    }

    router.delete(CategoryController.destroy(props.category.id), {
        preserveScroll: true,
        onError: (errors) => {
            if (errors.category) {
                toast.error(errors.category);
            }
        },
    });
}
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <SidebarGroupAction :title="t('chat.category_actions')">
                <MoreHorizontal />
                <span class="sr-only">{{ t('chat.category_actions') }}</span>
            </SidebarGroupAction>
        </DropdownMenuTrigger>
        <DropdownMenuContent side="right" align="start">
            <DropdownMenuItem @select="creatingChannel = true">
                <Plus /> {{ t('chat.create_channel') }}
            </DropdownMenuItem>
            <DropdownMenuItem @select="renaming = true">
                <Pencil /> {{ t('chat.rename_category') }}
            </DropdownMenuItem>
            <DropdownMenuItem @select="move('up')">
                <ArrowUp /> {{ t('chat.move_up') }}
            </DropdownMenuItem>
            <DropdownMenuItem @select="move('down')">
                <ArrowDown /> {{ t('chat.move_down') }}
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem variant="destructive" @select="destroy">
                <Trash2 /> {{ t('chat.delete_category') }}
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>

    <RenameCategoryDialog v-model:open="renaming" :category="category" />
    <CreateChannelDialog v-model:open="creatingChannel" :category="category" />
</template>
