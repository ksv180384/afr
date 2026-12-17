<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { escapeHtml } from '@vue/shared';

const props = defineProps({
  title: { type: String, required: true },
  description: { type: String, default: '' },
  ogTitle: { type: String, default: '' },
  ogDescription: { type: String, default: '' },
  ogImage: { type: String, default: '' },
  canonicalUrl: { type: String, default: '' },
  noIndex: { type: Boolean, default: false },
  robots: { type:String, default:null },
  jsonLd: { type: [Object, Array], default: null },
});

const page = usePage();
const currentUrl = computed(() => page.props?.ziggy?.location || (typeof window==='undefined' ? '' : window.location.href));
const resolvedCanonical = computed(() => props.canonicalUrl || currentUrl.value);
const resolvedOgTitle = computed(() => props.ogTitle || props.title);
const resolvedOgDescription = computed(() => props.ogDescription || props.description);

// Inertia 1.x serializes Head children and attributes as raw HTML strings.
const jsonLdScript = computed(() => {
  if (!props.jsonLd) return null;
  return JSON.stringify(props.jsonLd).replaceAll('<', String.fromCharCode(92)+'u003c');
});
</script>

<template>
  <Head>
    <title>{{ escapeHtml(title) }}</title>
    <meta head-key="description" v-if="description" name="description" :content="escapeHtml(description)" />
    <meta v-if="noIndex || robots" head-key="robots" name="robots" :content="escapeHtml(robots || 'noindex, follow')" />
    <link head-key="canonical" rel="canonical" :href="escapeHtml(resolvedCanonical)" />
    <meta head-key="og:url" property="og:url" :content="escapeHtml(resolvedCanonical)" />
    <meta head-key="og:title" property="og:title" :content="escapeHtml(resolvedOgTitle)" />
    <meta v-if="resolvedOgDescription" head-key="og:description" property="og:description" :content="escapeHtml(resolvedOgDescription)" />
    <meta v-if="ogImage" head-key="og:image" property="og:image" :content="escapeHtml(ogImage)" />
    <meta v-if="ogImage" head-key="twitter:image" name="twitter:image" :content="escapeHtml(ogImage)" />
    <meta head-key="twitter:title" name="twitter:title" :content="escapeHtml(resolvedOgTitle)" />
    <meta v-if="resolvedOgDescription" head-key="twitter:description" name="twitter:description" :content="escapeHtml(resolvedOgDescription)" />
    <component v-if="jsonLdScript" :is="'script'" head-key="jsonld" type="application/ld+json" >{{ jsonLdScript }}</component>
  </Head>
</template>
