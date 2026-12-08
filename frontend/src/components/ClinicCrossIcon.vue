<script setup>
defineProps({
  size: {
    type: [Number, String],
    default: 30,
  },
})
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 36 36"
    fill="none"
    xmlns="http://www.w3.org/2000/svg"
    aria-hidden="true"
  >
    <rect x="2" y="2" width="32" height="32" rx="7" fill="#FFFFFF" />
    <path
      d="M15 9.5H21V15H26.5V21H21V26.5H15V21H9.5V15H15V9.5Z"
      fill="#DC2626"
    />
  </svg>
</template>
