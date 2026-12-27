<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useTemplateRef } from 'vue';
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
</script>

<template>
    <div class="space-y-6">
        <Heading
            variant="small"
            title="Delete account"
            description="Delete your account and all of its resources"
        />
        <div
            class="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10"
        >
            <div class="relative space-y-0.5 text-red-600 dark:text-red-100">
                <p class="font-medium">Warning</p>
                <p class="text-sm">
                    Please proceed with caution, this cannot be undone.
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
                        >Delete account</Button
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
                            <DialogTitle
                                >Are you sure you want to delete your
                                account?</DialogTitle
                            >
                            <DialogDescription>
                                Your profile, email address, avatar and
                                attachments are erased for good. Enter your
                                password to confirm.
                            </DialogDescription>
                        </DialogHeader>

                        <fieldset class="grid gap-2 text-sm">
                            <legend class="mb-1 font-medium">
                                Your messages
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
                                    >Keep them, shown as written by
                                    <em>Deleted Member</em>, so conversations
                                    stay readable.</span
                                >
                            </label>
                            <label class="flex items-start gap-2">
                                <input
                                    type="radio"
                                    name="delete_messages"
                                    value="1"
                                    class="mt-1"
                                />
                                <span>Delete all of them as well.</span>
                            </label>
                        </fieldset>
                        <InputError :message="errors.account" />

                        <div class="grid gap-2">
                            <Label for="password" class="sr-only"
                                >Password</Label
                            >
                            <PasswordInput
                                id="password"
                                name="password"
                                ref="passwordInput"
                                placeholder="Password"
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
                                    Cancel
                                </Button>
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                                data-test="confirm-delete-account-button"
                            >
                                Delete account
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
