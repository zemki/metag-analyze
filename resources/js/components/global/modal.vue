<template>
    <transition name="fade">
        <div v-if="visible" class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-end justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 z-40 transition-opacity" @click="cancel">
                    <div class="absolute inset-0 bg-gray-500 opacity-75"></div>
                </div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                <div :class="['inline-block overflow-hidden text-left align-bottom transition-all transform bg-white rounded-lg shadow-xl sm:align-middle sm:w-full sm:my-8 sm:p-6 relative z-50', sizeClass]">
                    <div class="sm:flex sm:items-start">
                        <div class="mt-3 text-center sm:mt-0 sm:text-left w-full">
                            <h3 class="text-lg font-medium leading-6 text-gray-900" id="modal-title">
                                {{ title }}
                            </h3>
                            <div class="mt-2">
                                <slot></slot>
                            </div>
                        </div>
                    </div>
                    <div class="mt-5 sm:mt-4 sm:flex sm:flex-row-reverse">
                        <button type="button" @click="confirm" :class="confirmButtonClass">
                            {{ confirmText }}
                        </button>
                        <!-- Optional Buttons Slot -->
                        <slot name="extra-buttons"></slot>
                        <button type="button" @click="cancel" class="inline-flex justify-center w-full px-4 py-2 mt-3 text-base font-medium text-gray-700 bg-white border border-gray-300 rounded-md shadow-xs hover:bg-gray-50 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:mt-0 sm:w-auto sm:text-sm">
                            {{ cancelText }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </transition>
</template>

<script>
import { trans } from '@/utils/trans';

export default {
    props: {
        title: {
            type: String,
            required: true,
        },
        visible: {
            type: Boolean,
            default: false,
        },
        confirmText: {
            type: String,
            default: () => trans('Confirm'),
        },
        cancelText: {
            type: String,
            default: () => trans('Cancel'),
        },
        danger: {
            type: Boolean,
            default: false,
        },
        // Modal width preset. 'md' is the historical default; 'lg' is used
        // by the redesigned Edit Entry modal so chip-button rows can breathe.
        size: {
            type: String,
            default: 'md',
            validator: (v) => ['sm', 'md', 'lg', 'xl'].includes(v),
        },
    },
    emits: ['confirm', 'cancel', 'update:visible'],
    computed: {
        confirmButtonClass() {
            if (this.danger) {
                return 'inline-flex justify-center w-full px-4 py-2 text-base font-medium text-white bg-red-600 border border-transparent rounded-md shadow-xs hover:bg-red-700 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-red-500 sm:ml-3 sm:w-auto sm:text-sm';
            }
            return 'inline-flex justify-center w-full px-4 py-2 text-base font-medium text-white bg-blue-600 border border-transparent rounded-md shadow-xs hover:bg-blue-700 focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:ml-3 sm:w-auto sm:text-sm';
        },
        sizeClass() {
            return {
                sm: 'sm:max-w-md',
                md: 'sm:max-w-lg',
                lg: 'sm:max-w-2xl',
                xl: 'sm:max-w-4xl',
            }[this.size] || 'sm:max-w-lg';
        },
    },
    mounted() {
        document.addEventListener('keydown', this.handleKeydown);
    },
    beforeUnmount() {
        document.removeEventListener('keydown', this.handleKeydown);
    },
    methods: {
        confirm() {
            this.$emit('confirm');
            this.$emit('update:visible', false);
        },
        cancel() {
            this.$emit('cancel');
            this.$emit('update:visible', false);
        },
        handleKeydown(event) {
            if (this.visible && event.key === 'Escape') {
                event.preventDefault();
                this.cancel();
            }
        },
    },
};
</script>

<style scoped>
.fade-enter-active, .fade-leave-active {
    transition: opacity 0.3s ease;
}
.fade-enter-from, .fade-leave-to {
    opacity: 0;
}
</style>
