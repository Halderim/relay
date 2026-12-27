<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AvatarController from '@/actions/App/Http/Controllers/Settings/AvatarController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import MemberAvatar from '@/components/chat/MemberAvatar.vue';
import type { DataExportState } from '@/components/DataExport.vue';
import DataExport from '@/components/DataExport.vue';
import DeleteAccount from '@/components/DeleteAccount.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/composables/useTranslations';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    },
});

defineProps<{
    /** The Owner hands over ownership before deleting their account. */
    isOwner: boolean;
    dataExport: DataExportState;
    exportKeepDays: number;
}>();

const page = usePage();
const member = computed(() => page.props.auth.member);
const { t } = useTranslations();

const avatarInput = ref<HTMLInputElement | null>(null);
const avatarError = ref<string | undefined>();
const avatarBusy = ref(false);

/** Upload as soon as a file is picked. */
function uploadAvatar(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    router.post(
        AvatarController.update().url,
        { avatar: file },
        {
            preserveScroll: true,
            onStart: () => (avatarBusy.value = true),
            onFinish: () => (avatarBusy.value = false),
            onSuccess: () => (avatarError.value = undefined),
            onError: (errors) => (avatarError.value = errors.avatar),
        },
    );
}

function removeAvatar(): void {
    router.delete(AvatarController.destroy().url, {
        preserveScroll: true,
        onStart: () => (avatarBusy.value = true),
        onFinish: () => (avatarBusy.value = false),
    });
}
</script>

<template>
    <Head title="Profile settings" />

    <h1 class="sr-only">Profile settings</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Profile"
            :description="t('members.profile_description')"
        />

        <div class="grid gap-2">
            <Label>{{ t('members.avatar') }}</Label>
            <div class="flex items-center gap-4">
                <MemberAvatar :member="member" size="lg" />
                <div class="flex flex-wrap gap-2">
                    <input
                        ref="avatarInput"
                        type="file"
                        class="hidden"
                        accept="image/jpeg,image/png,image/gif,image/webp"
                        @change="uploadAvatar"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="avatarBusy"
                        @click="avatarInput?.click()"
                    >
                        {{
                            member.avatar
                                ? t('members.avatar_replace')
                                : t('members.avatar_upload')
                        }}
                    </Button>
                    <Button
                        v-if="member.avatar"
                        type="button"
                        variant="ghost"
                        :disabled="avatarBusy"
                        @click="removeAvatar"
                    >
                        {{ t('members.avatar_remove') }}
                    </Button>
                </div>
            </div>
            <p class="text-sm text-muted-foreground">
                {{ t('members.avatar_hint') }}
            </p>
            <InputError :message="avatarError" />
        </div>

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="username">{{ t('members.username') }}</Label>
                <Input
                    id="username"
                    class="mt-1 block w-full"
                    name="username"
                    :default-value="member.username"
                    required
                    autocomplete="username"
                    autocapitalize="none"
                    aria-describedby="username-hint"
                />
                <p id="username-hint" class="text-sm text-muted-foreground">
                    {{ t('members.username_hint') }}
                </p>
                <InputError class="mt-2" :message="errors.username" />
            </div>

            <div class="grid gap-2">
                <Label for="display_name">{{
                    t('members.display_name')
                }}</Label>
                <Input
                    id="display_name"
                    class="mt-1 block w-full"
                    name="display_name"
                    :default-value="member.display_name"
                    required
                    autocomplete="name"
                    aria-describedby="display-name-hint"
                />
                <p id="display-name-hint" class="text-sm text-muted-foreground">
                    {{ t('members.display_name_hint') }}
                </p>
                <InputError class="mt-2" :message="errors.display_name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="member.email"
                    required
                    autocomplete="username"
                    placeholder="Email address"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div v-if="page.props.mustVerifyEmail && !member.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    Your email address is unverified.
                    <Link
                        :href="send()"
                        as="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        Click here to re-send the verification email.
                    </Link>
                </p>

                <div
                    v-if="page.props.status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-profile-button"
                    >Save</Button
                >
            </div>
        </Form>
    </div>

    <DataExport :data-export="dataExport" :keep-days="exportKeepDays" />

    <DeleteAccount :is-owner="isOwner" />
</template>
