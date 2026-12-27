<script lang="ts" setup>
import type { HTMLAttributes } from "vue"
import { useTranslations } from "@/composables/useTranslations"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()

const { t } = useTranslations()
</script>

<template>
  <nav
    :aria-label="t('chat.ui.breadcrumb')"
    data-slot="breadcrumb"
    :class="props.class"
  >
    <slot />
  </nav>
</template>
