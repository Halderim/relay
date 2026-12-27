<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import JoinController from '@/actions/App/Http/Controllers/Joining/JoinController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTranslations } from '@/composables/useTranslations';
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';
import { login } from '@/routes';

const props = defineProps<{
    /** invite: register through a usable Invite; open: register under Open; request: send a Join Request; closed: invite-only without an Invite; invalid: an unusable Invite. */
    mode: 'invite' | 'open' | 'request' | 'closed' | 'invalid';
    code?: string;
    reason?: string | null;
    passwordRules: string;
}>();

const { t } = useTranslations();
const page = usePage();

const title = computed(() => {
    switch (props.mode) {
        case 'closed':
            return t('joining.closed_title');
        case 'invalid':
            return t('joining.invalid_title');
        default:
            return t('joining.join_title', { instance: page.props.name });
    }
});

const description = computed(() => {
    switch (props.mode) {
        case 'invite':
            return t('joining.invite_description');
        case 'open':
            return t('joining.open_description');
        case 'request':
            return t('joining.request_description');
        case 'closed':
            return t('joining.closed_description');
        default:
            return props.reason ?? '';
    }
});

const form = computed(() =>
    props.mode === 'invite' && props.code
        ? JoinController.acceptInvite.form(props.code)
        : JoinController.store.form(),
);
</script>

<template>
    <Head :title="title" />

    <AuthLayout :title="title" :description="description">
        <Form
            v-if="mode !== 'closed' && mode !== 'invalid'"
            v-bind="form"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="grid gap-6">
                <InputError :message="errors.invite" />

                <div class="grid gap-2">
                    <Label for="email">{{ t('access.email') }}</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        required
                        v-focus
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
                    data-test="join-button"
                >
                    <Spinner v-if="processing" />
                    {{
                        mode === 'request'
                            ? t('joining.send_request')
                            : t('joining.create_account')
                    }}
                </Button>
            </div>
        </Form>

        <p class="text-center text-sm text-muted-foreground">
            {{ t('joining.have_account') }}
            <TextLink :href="login()">{{ t('joining.log_in') }}</TextLink>
        </p>
    </AuthLayout>
</template>
