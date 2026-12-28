<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import ChannelController from '@/actions/App/Http/Controllers/Chat/ChannelController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/composables/useTranslations';
import type { SidebarCategory } from '@/types';

defineProps<{
    category: SidebarCategory;
}>();

const { t } = useTranslations();
// Controlled from outside (the Category menu) or through the default slot as trigger.
const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger v-if="$slots.default" as-child>
            <slot />
        </DialogTrigger>
        <DialogContent>
            <Form
                v-bind="ChannelController.store.form()"
                reset-on-success
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="open = false"
            >
                <DialogHeader>
                    <DialogTitle>{{ t('chat.create_channel') }}</DialogTitle>
                    <DialogDescription>
                        {{
                            t('chat.create_channel_in', {
                                category: category.name,
                            })
                        }}
                    </DialogDescription>
                </DialogHeader>

                <input type="hidden" name="category_id" :value="category.id" />
                <InputError :message="errors.category_id" />

                <div class="grid gap-2">
                    <Label :for="`channel-name-${category.id}`">{{
                        t('chat.channel_name')
                    }}</Label>
                    <Input
                        :id="`channel-name-${category.id}`"
                        name="name"
                        required
                        maxlength="100"
                        autocomplete="off"
                    />
                    <InputError :message="errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label :for="`channel-description-${category.id}`">{{
                        t('chat.channel_description')
                    }}</Label>
                    <Input
                        :id="`channel-description-${category.id}`"
                        name="description"
                        maxlength="1024"
                        autocomplete="off"
                    />
                    <InputError :message="errors.description" />
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">
                            {{ t('chat.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        {{ t('chat.create') }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
