<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import CategoryController from '@/actions/App/Http/Controllers/Chat/CategoryController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/composables/useTranslations';
import type { SidebarCategory } from '@/types';

defineProps<{
    category: SidebarCategory;
}>();

const open = defineModel<boolean>('open', { required: true });
const { t } = useTranslations();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <Form
                v-bind="CategoryController.update.form(category.id)"
                :options="{ preserveScroll: true }"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="open = false"
            >
                <DialogHeader>
                    <DialogTitle>{{ t('chat.rename_category') }}</DialogTitle>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label :for="`category-rename-${category.id}`">{{
                        t('chat.category_name')
                    }}</Label>
                    <Input
                        :id="`category-rename-${category.id}`"
                        name="name"
                        :default-value="category.name"
                        required
                        maxlength="100"
                        autocomplete="off"
                    />
                    <InputError :message="errors.name" />
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">
                            {{ t('chat.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        {{ t('chat.save') }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
