<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check, Minus, X } from '@lucide/vue';
import { computed } from 'vue';
import ChannelOverrideController from '@/actions/App/Http/Controllers/Chat/ChannelOverrideController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useTranslations } from '@/composables/useTranslations';
import { cn } from '@/lib/utils';

type State = 'allow' | 'inherit' | 'deny';

const props = defineProps<{
    channelId: number;
    role: {
        id: number;
        name: string;
        isEveryone: boolean;
        editable: boolean;
        allow: string[];
        deny: string[];
    };
    permissions: { value: string; label: string }[];
    editablePermissions: string[];
}>();

const { t } = useTranslations();

const form = useForm({
    allow: [...props.role.allow],
    deny: [...props.role.deny],
});

function stateOf(permission: string): State {
    if (form.allow.includes(permission)) {
        return 'allow';
    }

    return form.deny.includes(permission) ? 'deny' : 'inherit';
}

function set(permission: string, state: State): void {
    form.allow = form.allow.filter((value) => value !== permission);
    form.deny = form.deny.filter((value) => value !== permission);

    if (state === 'allow') {
        form.allow.push(permission);
    } else if (state === 'deny') {
        form.deny.push(permission);
    }
}

function mayChange(permission: string): boolean {
    return (
        props.role.editable && props.editablePermissions.includes(permission)
    );
}

// The server answers with errors on the whole row (role, permissions) as well as per field.
const errorMessages = computed(() =>
    Object.values(form.errors as Record<string, string>),
);

function save(): void {
    form.put(
        ChannelOverrideController.update([props.channelId, props.role.id]).url,
        { preserveScroll: true },
    );
}

const states: {
    state: State;
    icon: typeof Check;
    label: string;
    active: string;
}[] = [
    {
        state: 'deny',
        icon: X,
        label: 'chat.overrides.deny',
        active: 'bg-red-600 text-white hover:bg-red-600/90',
    },
    {
        state: 'inherit',
        icon: Minus,
        label: 'chat.overrides.inherit',
        active: 'bg-muted-foreground text-background hover:bg-muted-foreground/90',
    },
    {
        state: 'allow',
        icon: Check,
        label: 'chat.overrides.allow',
        active: 'bg-green-600 text-white hover:bg-green-600/90',
    },
];
</script>

<template>
    <section class="rounded-lg border p-4">
        <header class="mb-3 flex items-center justify-between gap-2">
            <h3 class="font-medium">{{ role.name }}</h3>
            <span v-if="!role.editable" class="text-xs text-muted-foreground">
                {{ t('chat.overrides.locked') }}
            </span>
        </header>

        <ul class="divide-y">
            <li
                v-for="permission in permissions"
                :key="permission.value"
                class="flex items-center justify-between gap-4 py-2 text-sm"
            >
                <span>{{ permission.label }}</span>
                <div
                    class="flex overflow-hidden rounded-md border"
                    role="radiogroup"
                    :aria-label="`${role.name}: ${permission.label}`"
                >
                    <button
                        v-for="option in states"
                        :key="option.state"
                        type="button"
                        role="radio"
                        :aria-checked="
                            stateOf(permission.value) === option.state
                        "
                        :title="t(option.label)"
                        :disabled="!mayChange(permission.value)"
                        :class="
                            cn(
                                'flex size-8 items-center justify-center transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                                stateOf(permission.value) === option.state
                                    ? option.active
                                    : 'hover:bg-muted',
                            )
                        "
                        @click="set(permission.value, option.state)"
                    >
                        <component :is="option.icon" class="size-4" />
                        <span class="sr-only">{{ t(option.label) }}</span>
                    </button>
                </div>
            </li>
        </ul>

        <InputError
            v-for="message in errorMessages"
            :key="message"
            class="mt-2"
            :message="message"
        />

        <div v-if="role.editable" class="mt-3 flex justify-end">
            <Button
                size="sm"
                :disabled="form.processing || !form.isDirty"
                @click="save"
            >
                {{ t('chat.save') }}
            </Button>
        </div>
    </section>
</template>
