<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();

/** The Instance's logo (a Setting), else the built-in mark. */
const page = usePage();
</script>

<template>
    <img
        v-if="page.props.branding?.logoUrl"
        :src="page.props.branding.logoUrl"
        :alt="page.props.name"
        :class="[className, 'object-contain']"
        v-bind="$attrs"
    />
    <svg
        v-else
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        :class="className"
        v-bind="$attrs"
    >
        <!-- A speech bubble, the same mark as the built-in app icons in public/icons. -->
        <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
    </svg>
</template>
