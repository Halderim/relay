<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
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
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/composables/useTranslations';

defineProps<{
    /** The Owner can't delete their account before handing over ownership. */
    isOwner: boolean;
}>();

const passwordInput = useTemplateRef('passwordInput');
const { t } = useTranslations();

/** The text around the emphasised "Deleted Member" in the keep option. */
const keepMessages = computed(() => {
    const [before, after = ''] = t('members.deletion.keep_messages').split(
        ':member',
    );

    return [before, after];
});
</script>

<template>
    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('account.delete.title')"
            :description="t('account.delete.description')"
        />
        <div
            class="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10"
        >
            <div class="relative space-y-0.5 text-red-600 dark:text-red-100">
                <p class="font-medium">{{ t('account.delete.warning') }}</p>
                <p class="text-sm">
                    {{ t('account.delete.warning_text') }}
                </p>
            </div>
            <p v-if="isOwner" class="text-sm text-red-600 dark:text-red-100">
                {{ t('members.deletion.owner_first') }}
            </p>
            <Dialog v-else>
                <DialogTrigger as-child>
                    <Button
                        variant="destructive"
                        data-test="delete-account-button"
                        >{{ t('account.delete.submit') }}</Button
                    >
                </DialogTrigger>
                <DialogContent>
                    <Form
                        v-bind="ProfileController.destroy.form()"
                        reset-on-success
                        @error="() => passwordInput?.focus()"
                        :options="{
                            preserveScroll: true,
                        }"
                        class="space-y-6"
                        v-slot="{ errors, processing, reset, clearErrors }"
                    >
                        <DialogHeader class="space-y-3">
                            <DialogTitle>{{
                                t('members.deletion.confirm_title')
                            }}</DialogTitle>
                            <DialogDescription>
                                {{ t('members.deletion.confirm_description') }}
                            </DialogDescription>
                        </DialogHeader>

                        <fieldset class="grid gap-2 text-sm">
                            <legend class="mb-1 font-medium">
                                {{ t('members.deletion.messages') }}
                            </legend>
                            <label class="flex items-start gap-2">
                                <input
                                    type="radio"
                                    name="delete_messages"
                                    value="0"
                                    checked
                                    class="mt-1"
                                />
                                <span
                                    >{{ keepMessages[0]
                                    }}<em>{{
                                        t('members.deletion.deleted_member')
                                    }}</em
                                    >{{ keepMessages[1] }}</span
                                >
                            </label>
                            <label class="flex items-start gap-2">
                                <input
                                    type="radio"
                                    name="delete_messages"
                                    value="1"
                                    class="mt-1"
                                />
                                <span>{{
                                    t('members.deletion.delete_messages')
                                }}</span>
                            </label>
                        </fieldset>
                        <InputError :message="errors.account" />

                        <div class="grid gap-2">
                            <Label for="password" class="sr-only">{{
                                t('account.password')
                            }}</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                ref="passwordInput"
                                :placeholder="t('account.password')"
                            />
                            <InputError :message="errors.password" />
                        </div>

                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button
                                    variant="secondary"
                                    @click="
                                        () => {
                                            clearErrors();
                                            reset();
                                        }
                                    "
                                >
                                    {{ t('account.cancel') }}
                                </Button>
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                                data-test="confirm-delete-account-button"
                            >
                                {{ t('account.delete.submit') }}
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
