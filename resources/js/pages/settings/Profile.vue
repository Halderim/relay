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
                title: 'account.breadcrumbs.profile',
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
    /** Megabytes, from the Admin Panel. */
    avatarMaxSize: number;
    /** Language codes and each language in its own name. */
    languages: Record<string, string>;
    /** The Instance's default language, used while the Member hasn't chosen one. */
    defaultLanguage: string;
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
    <Head :title="t('account.profile.title')" />

    <h1 class="sr-only">{{ t('account.profile.title') }}</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            :title="t('account.profile.heading')"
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
                {{ t('members.avatar_hint', { max: avatarMaxSize }) }}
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
                <Label for="email">{{ t('account.email_address') }}</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="member.email"
                    required
                    autocomplete="username"
                    :placeholder="t('account.email_address')"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="locale">{{ t('account.profile.language') }}</Label>
                <select
                    id="locale"
                    name="locale"
                    class="mt-1 h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none dark:bg-input/30"
                >
                    <option value="" :selected="!member.locale">
                        {{
                            t('account.profile.language_default', {
                                language: languages[defaultLanguage],
                            })
                        }}
                    </option>
                    <option
                        v-for="(name, code) in languages"
                        :key="code"
                        :value="code"
                        :selected="member.locale === code"
                    >
                        {{ name }}
                    </option>
                </select>
                <p class="text-sm text-muted-foreground">
                    {{ t('account.profile.language_hint') }}
                </p>
                <InputError class="mt-2" :message="errors.locale" />
            </div>

            <div v-if="page.props.mustVerifyEmail && !member.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    {{ t('account.profile.unverified') }}
                    <Link
                        :href="send()"
                        as="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        {{ t('account.profile.resend') }}
                    </Link>
                </p>

                <div
                    v-if="page.props.status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    {{ t('account.profile.link_sent') }}
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button
                    :disabled="processing"
                    data-test="update-profile-button"
                    >{{ t('account.save') }}</Button
                >
            </div>
        </Form>
    </div>

    <DataExport :data-export="dataExport" :keep-days="exportKeepDays" />

    <DeleteAccount :is-owner="isOwner" />
</template>
