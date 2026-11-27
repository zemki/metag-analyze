<template>
  <div class="fixed inset-0 z-50 overflow-y-auto">
    <div class="fixed inset-0 bg-black/50 z-40" @click="$emit('close')"></div>

    <div class="flex min-h-full items-center justify-center p-2 sm:p-4 relative z-50">
      <div class="relative flex flex-col w-full sm:w-[80vw] h-[94vh] bg-white rounded-lg shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-200 shrink-0">
          <h3 class="text-base font-medium text-gray-900">{{ title }}</h3>
          <button type="button" data-test="overlay-close" :aria-label="trans('Close')" @click="$emit('close')" class="text-gray-400 hover:text-gray-600">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
          </button>
        </div>

        <div class="flex-1 min-h-0 overflow-y-auto">
          <slot />
        </div>

        <div v-if="$slots.footer" class="flex items-center justify-end gap-3 px-4 py-2 border-t border-gray-200 bg-gray-50 shrink-0">
          <slot name="footer" />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { trans } from '@/utils/trans';

/**
 * Large overlay with a slim title bar and button bar: 80% of the page width
 * and nearly its full height, like the questionnaire editor.
 */
defineProps({
  title: {
    type: String,
    required: true,
  },
});

defineEmits(['close']);
</script>
