<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Copy, Trash2 } from '@lucide/vue';
import { toast } from 'vue-sonner';
import InviteController from '@/actions/App/Http/Controllers/Joining/InviteController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/composables/useTranslations';

type Invite = {
    id: number;
    url: string;
    uses: number;
    max_uses: number | null;
    expires_at: string | null;
    created_at: string | null;
    state: 'usable' | 'revoked' | 'expired' | 'used_up';
    stateLabel: string;
};

defineProps<{
    invites: Invite[];
    canCreate: boolean;
    expiryOptions: { value: number; label: string }[];
    maxUsesOptions: number[];
}>();

const { t, locale } = useTranslations();

const form = useForm<{ expires_in: number | null; max_uses: number | null }>({
    expires_in: 10080,
    max_uses: null,
});

function create(): void {
    form.post(InviteController.store.url(), { preserveScroll: true });
}

async function copy(invite: Invite): Promise<void> {
    await navigator.clipboard.writeText(invite.url);
    toast.success(t('joining.copied'));
}

function revoke(invite: Invite): void {
    if (window.confirm(t('joining.revoke_confirm'))) {
        router.delete(InviteController.destroy(invite.id), {
            preserveScroll: true,
        });
    }
}

function formatDate(value: string | null): string {
    return value === null
        ? t('joining.never')
        : new Date(value).toLocaleString(locale(), {
              dateStyle: 'medium',
              timeStyle: 'short',
          });
}

const selectClass =
    'h-9 rounded-md border border-input bg-transparent dark:bg-input/30 px-3 text-sm shadow-xs';
</script>

<template>
    <Head :title="t('joining.invites')" />

    <div class="mx-auto w-full max-w-3xl space-y-10 px-4 py-6">
        <Heading
            :title="t('joining.invites')"
            :description="t('joining.invites_description')"
        />

        <section v-if="canCreate" class="space-y-4 rounded-lg border p-4">
            <h3 class="font-medium">{{ t('joining.new_invite') }}</h3>
            <form
                class="flex flex-wrap items-end gap-4"
                @submit.prevent="create"
            >
                <div class="grid gap-2">
                    <Label for="expires_in">{{
                        t('joining.expires_after')
                    }}</Label>
                    <select
                        id="expires_in"
                        v-model="form.expires_in"
                        :class="selectClass"
                    >
                        <option
                            v-for="option in expiryOptions"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                        <option :value="null">{{ t('joining.never') }}</option>
                    </select>
                    <InputError :message="form.errors.expires_in" />
                </div>
                <div class="grid gap-2">
                    <Label for="max_uses">{{ t('joining.max_uses') }}</Label>
                    <select
                        id="max_uses"
                        v-model="form.max_uses"
                        :class="selectClass"
                    >
                        <option :value="null">
                            {{ t('joining.unlimited') }}
                        </option>
                        <option
                            v-for="option in maxUsesOptions"
                            :key="option"
                            :value="option"
                        >
                            {{ option }}
                        </option>
                    </select>
                    <InputError :message="form.errors.max_uses" />
                </div>
                <Button type="submit" :disabled="form.processing">
                    {{ t('joining.create') }}
                </Button>
            </form>
        </section>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('joining.cannot_create') }}
        </p>

        <section class="space-y-3">
            <p
                v-if="invites.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('joining.no_invites') }}
            </p>
            <article
                v-for="invite in invites"
                :key="invite.id"
                class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-lg border p-4 text-sm"
                :class="{ 'opacity-60': invite.state !== 'usable' }"
            >
                <div class="min-w-0 flex-1 space-y-1">
                    <code class="block truncate font-mono text-xs">{{
                        invite.url
                    }}</code>
                    <p class="text-muted-foreground">
                        {{ t('joining.uses') }}: {{ invite.uses
                        }}{{
                            invite.max_uses !== null
                                ? ` / ${invite.max_uses}`
                                : ''
                        }}
                        · {{ t('joining.expires') }}:
                        {{ formatDate(invite.expires_at) }}
                    </p>
                </div>
                <Badge
                    :variant="
                        invite.state === 'usable' ? 'default' : 'secondary'
                    "
                >
                    {{ invite.stateLabel }}
                </Badge>
                <div v-if="invite.state === 'usable'" class="flex gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        :title="t('joining.copy')"
                        @click="copy(invite)"
                    >
                        <Copy class="size-4" />
                        <span class="sr-only">{{ t('joining.copy') }}</span>
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        :title="t('joining.revoke')"
                        @click="revoke(invite)"
                    >
                        <Trash2 class="size-4" />
                        <span class="sr-only">{{ t('joining.revoke') }}</span>
                    </Button>
                </div>
            </article>
        </section>
    </div>
</template>
