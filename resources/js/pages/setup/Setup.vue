<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import SetupController from '@/actions/App/Http/Controllers/SetupController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTranslations } from '@/composables/useTranslations';
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

defineProps<{
    passwordRules: string;
}>();

const { t } = useTranslations();
</script>

<template>
    <Head :title="t('setup.title')" />

    <AuthLayout :title="t('setup.title')" :description="t('setup.description')">
        <Form
            v-bind="SetupController.store.form()"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="grid gap-6">
                <div class="grid gap-2">
                    <Label for="instance_name">{{
                        t('setup.instance_name')
                    }}</Label>
                    <Input
                        id="instance_name"
                        name="instance_name"
                        required
                        v-focus
                    />
                    <InputError :message="errors.instance_name" />
                </div>

                <div class="grid gap-2">
                    <Label for="email">{{ t('setup.email') }}</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        required
                        autocomplete="email"
                    />
                    <InputError :message="errors.email" />
                </div>

                <div class="grid gap-2">
                    <Label for="username">{{ t('members.username') }}</Label>
                    <Input
                        id="username"
                        name="username"
                        required
                        autocomplete="username"
                        autocapitalize="none"
                        aria-describedby="username-hint"
                    />
                    <p id="username-hint" class="text-sm text-muted-foreground">
                        {{ t('members.username_hint') }}
                    </p>
                    <InputError :message="errors.username" />
                </div>

                <div class="grid gap-2">
                    <Label for="display_name">{{
                        t('members.display_name')
                    }}</Label>
                    <Input
                        id="display_name"
                        name="display_name"
                        required
                        autocomplete="name"
                    />
                    <InputError :message="errors.display_name" />
                </div>

                <div class="grid gap-2">
                    <Label for="password">{{ t('setup.password') }}</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        autocomplete="new-password"
                        :passwordrules="passwordRules"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password_confirmation">{{
                        t('setup.password_confirmation')
                    }}</Label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        required
                        autocomplete="new-password"
                        :passwordrules="passwordRules"
                    />
                    <InputError :message="errors.password_confirmation" />
                </div>

                <Button
                    type="submit"
                    class="mt-2 w-full"
                    :disabled="processing"
                    data-test="complete-setup-button"
                >
                    <Spinner v-if="processing" />
                    {{ t('setup.submit') }}
                </Button>
            </div>
        </Form>
    </AuthLayout>
</template>
