<template>
    <svg
        class="monthly-points-illustration"
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 320 180"
        width="320"
        height="180"
        fill="none"
        aria-hidden="true"
        focusable="false"
    >
        <ellipse cx="160" cy="100" rx="110" ry="72" fill="#FBF0F3" />
        <ellipse cx="164" cy="162" rx="108" ry="7" fill="#F3DEE4" />

        <!-- A target and arrow represent the monthly points goal. -->
        <path d="m183 120-10 38m33-38 11 38" stroke="#C77A90" stroke-width="5" stroke-linecap="round" />
        <circle cx="194" cy="81" r="49" fill="#A5112A" />
        <circle cx="194" cy="81" r="38" fill="#FFF7FA" />
        <circle cx="194" cy="81" r="27" fill="#DF93A8" />
        <circle cx="194" cy="81" r="16" fill="#FFF7FA" />
        <circle cx="194" cy="81" r="7" fill="#D7A64B" />
        <path d="m201 76 57-44" stroke="#721326" stroke-width="4" stroke-linecap="round" />
        <path d="m194 82 8-17 8 11z" fill="#721326" />
        <path d="m246 40 1-13 16-8-3 13-14 10 15 1 10-12-11 1" fill="#D7A64B" />

        <!-- Steps and a flag keep progress separate from actual user data. -->
        <rect x="65" y="139" width="31" height="22" rx="3" fill="#EBC1CE" />
        <rect x="96" y="121" width="31" height="40" rx="3" fill="#DF93A8" />
        <rect x="127" y="103" width="31" height="58" rx="3" fill="#A5112A" />
        <path d="M138 102V66" stroke="#721326" stroke-width="3" stroke-linecap="round" />
        <path d="M140 66h23l-7 9 7 9h-23z" fill="#E2B75E" />
        <path d="m74 129 5-4 5 4m21-19 5-4 5 4" stroke="#D7A64B" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />

        <circle cx="244" cy="141" r="19" fill="#E2B75E" />
        <circle cx="244" cy="141" r="14" stroke="#FFF2D3" stroke-width="1.5" />
        <path d="m244 131 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z" fill="#FFF7E6" />
        <path d="m83 42 2 7 7 2-7 2-2 7-2-7-7-2 7-2ZM271 97l2 5 5 2-5 2-2 5-2-5-5-2 5-2Z" fill="#D7A64B" />
        <path d="m108 36 3 5m-57 57 5-2m214-27 4-3" stroke="#C4617D" stroke-width="3" stroke-linecap="round" />
        <circle cx="72" cy="80" r="2.5" fill="#DF93A8" />
        <circle cx="116" cy="57" r="2.5" fill="#D7A64B" />
    </svg>
</template>

<style scoped>
.monthly-points-illustration {
    display: block;
    width: min(100%, 280px);
    height: auto;
    flex-shrink: 1;
}
</style>
