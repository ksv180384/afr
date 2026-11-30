<script setup>
import { ref, computed, nextTick, useAttrs } from 'vue';

defineOptions({ inheritAttrs: false });
const attrs = useAttrs();
const inputAttrs = () => Object.fromEntries(Object.entries(attrs).filter(([key]) => !['class', 'style'].includes(key)));

const props = defineProps({
  modelValue: { type: String, default: '' },
  size: {
    type: String,
    default: 'default',
    validator(value) {
      return ['large', 'default', 'small'].includes(value);
    }
  },
  nativeType: {
    type: String,
    default: 'text',
    validator(value) {
      return ['text', 'number', 'password', 'date', 'url'].includes(value);
    }
  },
  label: { type: String, default: null },
  placeholder: { type: String, default: '' },
  readonly: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
});
const emits = defineEmits(['update:modelValue']);

const refInput = ref(null);
const classSize = computed(() => `size-${props.size}`);
const onInput = (e) => {
  emits('update:modelValue', e.target.value);
}

const focus = (position = null) => {
  refInput.value.focus();
  if(position){
    nextTick(() => {
      refInput.value.selectionStart = position;
      refInput.value.selectionEnd = position;
    });
  }
}

defineExpose({
  focus,
  input: refInput,
});
</script>

<template>
  <div class="afr-input-component" :class="attrs.class" :style="attrs.style">
    <template v-if="label">
      <label :for="attrs.id">{{ label }}</label>
    </template>
    <div class="afr-input" :class="[classSize]">
      <input
        v-bind="inputAttrs()"
        ref="refInput"
        :type="nativeType"
        :placeholder="placeholder"
        :value="modelValue"
        :readonly="readonly"
        :disabled="disabled"
        @input="onInput"
      />
      <div v-if="$slots.suffix" class="afr-input-suffix">
        <slot name="suffix" />
      </div>
    </div>
  </div>
</template>

<style scoped>
.afr-input-component{

}

.afr-input-component>label{
  @apply text-sm;
}

.afr-input{
  @apply flex items-center overflow-clip rounded border border-gray-300;
}

.afr-input-suffix {
  @apply flex shrink-0 items-center;
}

.size-large{
  @apply text-xl;
}
.size-default{
  @apply text-base;
}
.size-small{
  @apply text-sm;
}

.afr-input input{
  @apply min-w-0 flex-1 px-3 py-1;
}

.is-prepend .afr-mixed-prepend .afr-input{
  @apply rounded-r-none border-r-0;
}

.is-prepend .afr-mixed-main .afr-input{
  @apply rounded-l-none;
}

.is-append .afr-mixed-main .afr-input{
  @apply rounded-r-none;
}

.is-append .afr-mixed-append .afr-input{
  @apply rounded-l-none border-l-0;
}
</style>
