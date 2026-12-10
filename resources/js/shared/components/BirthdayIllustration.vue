<template>
    <svg
        class="birthday-illustration"
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 320 180"
        width="320"
        height="180"
        fill="none"
        aria-hidden="true"
        focusable="false"
    >
        <ellipse cx="160" cy="100" rx="106" ry="72" fill="#FBF0F3" />
        <ellipse cx="164" cy="162" rx="105" ry="7" fill="#F3DEE4" />

        <!-- Balloons frame the cake without covering the greeting. -->
        <path d="M65 83c-9 20 14 27 6 55M251 72c12 22-13 36-5 65" stroke="#CBB6BD" stroke-width="1.5" stroke-linecap="round" />
        <ellipse cx="62" cy="58" rx="17" ry="23" transform="rotate(-14 62 58)" fill="#DF93A8" />
        <path d="m64 79-4 7 9-2" fill="#DF93A8" />
        <path d="M52 46c-3 4-4 9-3 14" stroke="#FFF" stroke-width="3" stroke-linecap="round" opacity=".75" />
        <ellipse cx="252" cy="47" rx="16" ry="21" transform="rotate(12 252 47)" fill="#E2B75E" />
        <path d="m250 66-4 7 8-1" fill="#E2B75E" />
        <path d="M247 35c-3 3-4 7-4 11" stroke="#FFF" stroke-width="3" stroke-linecap="round" opacity=".75" />

        <!-- A two-tier cake in DNY maroon, with three birthday candles. -->
        <ellipse cx="165" cy="155" rx="75" ry="10" fill="#E6C47D" />
        <ellipse cx="165" cy="152" rx="75" ry="9" fill="#FFF" stroke="#E8D5DB" />
        <path d="M111 111h108v30c0 9-108 9-108 0z" fill="#A5112A" />
        <path d="M111 133c27 7 81 7 108 0" stroke="#D65E78" stroke-width="3" />
        <ellipse cx="165" cy="111" rx="54" ry="9" fill="#F6D6DF" />
        <path d="M125 88h80v25c0 9-80 9-80 0z" fill="#EAB4C4" />
        <path d="M125 89c0 5 6 5 6 10s8 5 8-1 8-6 8 0 8 6 8 0 8-6 8 0 8 6 8 0 8-6 8 0 8 6 8 0 8-6 8-1 6 5 6-8" fill="#FFF7FA" />
        <ellipse cx="165" cy="87" rx="40" ry="8" fill="#FFF7FA" />
        <g stroke-linecap="round">
            <path d="M147 85V69M165 83V65M183 85V69" stroke="#A5112A" stroke-width="5" />
            <path d="m146 75 2 2m16-6 2 2m16 2 2 2" stroke="#F5CFD9" stroke-width="2" />
        </g>
        <path d="M147 56c-8 9-5 13 0 13s8-4 0-13ZM165 52c-8 9-5 13 0 13s8-4 0-13ZM183 56c-8 9-5 13 0 13s8-4 0-13Z" fill="#E2B75E" />
        <path d="M147 63v3m18-7v3m18 1v3" stroke="#FFF4D8" stroke-width="2" stroke-linecap="round" />
        <g fill="#F4D9A4">
            <circle cx="128" cy="124" r="2" /><circle cx="146" cy="126" r="2" />
            <circle cx="165" cy="127" r="2" /><circle cx="184" cy="126" r="2" /><circle cx="202" cy="124" r="2" />
        </g>

        <!-- Wrapped gifts. -->
        <rect x="74" y="135" width="36" height="25" rx="3" fill="#E2B75E" />
        <rect x="71" y="130" width="42" height="8" rx="2" fill="#EAC980" />
        <path d="M92 131v29" stroke="#A5112A" stroke-width="5" />
        <path d="M92 131c-19 0-17-16-9-12 5 2 9 12 9 12Zm0 0c19 0 17-16 9-12-5 2-9 12-9 12Z" stroke="#A5112A" stroke-width="3" stroke-linejoin="round" />
        <rect x="228" y="133" width="31" height="27" rx="3" fill="#DF93A8" />
        <rect x="225" y="128" width="37" height="8" rx="2" fill="#EAB4C4" />
        <path d="M244 129v31" stroke="#A5112A" stroke-width="4" />
        <path d="M244 128c-16 0-14-14-7-10 4 2 7 10 7 10Zm0 0c16 0 14-14 7-10-4 2-7 10-7 10Z" stroke="#A5112A" stroke-width="2.5" stroke-linejoin="round" />

        <!-- A few quiet sparks and confetti, rather than continuous animation. -->
        <path d="m101 33 2 7 7 2-7 2-2 7-2-7-7-2 7-2ZM211 25l2 6 6 2-6 2-2 6-2-6-6-2 6-2Z" fill="#D7A64B" />
        <path d="m87 83 4 5m135-9 5-3M131 33l3-5m57 13 4 3M41 107l5-2m229-12 3 5" stroke="#C4617D" stroke-width="3" stroke-linecap="round" />
        <circle cx="116" cy="64" r="2.5" fill="#D7A64B" />
        <circle cx="207" cy="60" r="2.5" fill="#DF93A8" />
        <circle cx="279" cy="122" r="2.5" fill="#D7A64B" />
    </svg>
</template>

<style scoped>
.birthday-illustration {
    display: block;
    width: min(100%, 280px);
    height: auto;
    flex-shrink: 1;
}
</style>
