<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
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
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/composables/useTranslations';
import { timeoutEnd } from '@/lib/moderation';
import type { TimeoutDuration } from '@/lib/moderation';
import { ban, timeout } from '@/routes/members';
import type { ListedMember } from '@/types';

/**
 * Put a Member in Timeout until a chosen time, or Ban them, with an optional
 * reason for the Moderation Log.
 */
const props = defineProps<{
    member: ListedMember | null;
    action: 'timeout' | 'ban';
}>();

const open = defineModel<boolean>('open', { required: true });

const { t } = useTranslations();
const durations: TimeoutDuration[] = ['10m', '1h', '1d', '1w', 'custom'];
const duration = ref<TimeoutDuration>('1h');
/** For "Until…": a local date and time from the picker. */
const custom = ref('');

const form = useForm({ until: '', reason: '' });

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
        duration.value = '1h';
        custom.value = '';
    }
});

const name = computed(() => props.member?.display_name ?? '');

function submit(): void {
    if (props.member === null) {
        return;
    }

    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (props.action === 'ban') {
        form.transform(({ reason }) => ({ reason })).post(
            ban(props.member.id).url,
            options,
        );

        return;
    }

    const until = timeoutEnd(duration.value, new Date(), custom.value);
    form.transform(({ reason }) => ({
        reason,
        until: until?.toISOString() ?? '',
    })).post(timeout(props.member.id).url, options);
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <form class="space-y-5" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            action === 'ban'
                                ? t('moderation.ban_title', { member: name })
                                : t('moderation.timeout_title', {
                                      member: name,
                                  })
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            action === 'ban'
                                ? t('moderation.ban_description')
                                : t('moderation.timeout_description')
                        }}
                    </DialogDescription>
                </DialogHeader>

                <fieldset v-if="action === 'timeout'" class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">
                        {{ t('moderation.duration') }}
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="option in durations"
                            :key="option"
                            class="flex cursor-pointer items-center gap-1.5 rounded-md border px-2.5 py-1 text-sm has-checked:border-primary has-checked:bg-primary/10"
                        >
                            <input
                                v-model="duration"
                                type="radio"
                                name="duration"
                                :value="option"
                                class="sr-only"
                            />
                            {{ t(`moderation.durations.${option}`) }}
                        </label>
                    </div>
                    <Input
                        v-if="duration === 'custom'"
                        v-model="custom"
                        type="datetime-local"
                        required
                        :aria-label="t('moderation.until')"
                    />
                    <InputError :message="form.errors.until" />
                </fieldset>

                <div class="grid gap-2">
                    <Label for="moderation-reason">
                        {{ t('moderation.reason_optional') }}
                    </Label>
                    <Input
                        id="moderation-reason"
                        v-model="form.reason"
                        maxlength="500"
                        autocomplete="off"
                    />
                    <InputError :message="form.errors.reason" />
                </div>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button">
                            {{ t('chat.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :variant="action === 'ban' ? 'destructive' : 'default'"
                        :disabled="form.processing"
                    >
                        {{
                            action === 'ban'
                                ? t('moderation.actions.ban')
                                : t('moderation.actions.timeout')
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
