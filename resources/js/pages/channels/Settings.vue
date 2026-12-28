<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import ChannelController from '@/actions/App/Http/Controllers/Chat/ChannelController';
import OverrideRow from '@/components/chat/OverrideRow.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslations } from '@/composables/useTranslations';

const props = defineProps<{
    channel: {
        id: number;
        name: string;
        description: string | null;
        category_id: number;
    };
    categories: { id: number; name: string }[];
    permissions: { value: string; label: string }[];
    editablePermissions: string[];
    roles: {
        id: number;
        name: string;
        isEveryone: boolean;
        editable: boolean;
        allow: string[];
        deny: string[];
    }[];
}>();

const { t } = useTranslations();

function destroy(): void {
    if (
        window.confirm(
            t('chat.delete_channel_confirm', { channel: props.channel.name }),
        )
    ) {
        router.delete(ChannelController.destroy(props.channel.id));
    }
}
</script>

<template>
    <Head :title="t('chat.channel_settings_of', { channel: channel.name })" />

    <div class="mx-auto w-full max-w-3xl space-y-10 px-4 py-6">
        <Link
            :href="ChannelController.show(channel.id)"
            class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" />
            {{ t('chat.back_to_channel', { channel: channel.name }) }}
        </Link>

        <section class="space-y-6">
            <Heading
                variant="small"
                :title="t('chat.channel_settings')"
                :description="t('chat.channel_settings_description')"
            />

            <Form
                v-bind="ChannelController.update.form(channel.id)"
                :options="{ preserveScroll: true }"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="channel-name">{{
                        t('chat.channel_name')
                    }}</Label>
                    <Input
                        id="channel-name"
                        name="name"
                        :default-value="channel.name"
                        required
                        maxlength="100"
                        autocomplete="off"
                    />
                    <InputError :message="errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="channel-description">{{
                        t('chat.channel_description')
                    }}</Label>
                    <Input
                        id="channel-description"
                        name="description"
                        :default-value="channel.description ?? ''"
                        maxlength="1024"
                        autocomplete="off"
                    />
                    <InputError :message="errors.description" />
                </div>

                <div class="grid gap-2">
                    <Label for="channel-category">{{
                        t('chat.category')
                    }}</Label>
                    <select
                        id="channel-category"
                        name="category_id"
                        class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30"
                    >
                        <option
                            v-for="category in categories"
                            :key="category.id"
                            :value="category.id"
                            :selected="category.id === channel.category_id"
                        >
                            {{ category.name }}
                        </option>
                    </select>
                    <InputError :message="errors.category_id" />
                </div>

                <Button type="submit" :disabled="processing">
                    {{ t('chat.save') }}
                </Button>
            </Form>
        </section>

        <section class="space-y-4">
            <Heading
                variant="small"
                :title="t('chat.overrides.title')"
                :description="t('chat.overrides.description')"
            />

            <OverrideRow
                v-for="role in roles"
                :key="`${channel.id}-${role.id}`"
                :channel-id="channel.id"
                :role="role"
                :permissions="permissions"
                :editable-permissions="editablePermissions"
            />
        </section>

        <section
            class="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10"
        >
            <div class="space-y-0.5 text-red-600 dark:text-red-100">
                <p class="font-medium">{{ t('chat.delete_channel') }}</p>
                <p class="text-sm">
                    {{ t('chat.delete_channel_description') }}
                </p>
            </div>
            <Button variant="destructive" @click="destroy">
                {{ t('chat.delete_channel') }}
            </Button>
        </section>
    </div>
</template>
