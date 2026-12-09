<script setup>
const model = defineModel({ type: String, required: true });
defineProps({ disabled: Boolean, segmented: Boolean });
</script>
<template>
  <div class="dialogue-model">
    <fieldset v-if="segmented" class="model-choices">
      <legend>Модель озвучки</legend>
      <el-radio-group v-model="model" aria-label="Модель озвучки" :disabled="disabled">
        <el-radio-button value="qwen3-tts">Qwen3-TTS</el-radio-button>
        <el-radio-button value="drama-3">Drama 3</el-radio-button>
      </el-radio-group>
    </fieldset>
    <label v-else>Модель озвучки
      <el-select v-model="model" aria-label="Модель озвучки" :disabled="disabled">
        <el-option value="qwen3-tts" label="Qwen3-TTS" />
        <el-option value="drama-3" label="Drama 3" />
      </el-select>
    </label>
    <details v-if="model === 'drama-3'">
      <summary>Файлы для Drama 3</summary>
      <p>Поместите файлы в папки вашей ComfyUI и перезапустите её.</p>
      <ul>
        <li><a href="https://huggingface.co/PedroMarinhoDev/Drama-3-ComfyUI/resolve/main/drama3_w4a8experts_bf16.safetensors?download=true">Модель W4A8</a> → <code>models/diffusion_models/</code></li>
        <li><a href="https://huggingface.co/PedroMarinhoDev/Drama-3-ComfyUI/resolve/main/drama3_codec.safetensors?download=true">Аудиокодек</a> → <code>models/vae/</code></li>
      </ul>
    </details>
  </div>
</template>
<style scoped>
.dialogue-model { display: grid; gap: .45rem; }
label { display: grid; gap: .25rem; font-size: .85rem; }
.model-choices { min-width: 0; border: 0; margin: 0; padding: 0; }
.model-choices legend { padding: 0; margin-bottom: .35rem; font-size: .82rem; font-weight: 600; }
.el-select { width: 12rem; max-width: 100%; }
details { color: var(--el-text-color-regular); font-size: .8rem; }
summary { cursor: pointer; }
a { color: var(--el-color-primary); }
</style>
