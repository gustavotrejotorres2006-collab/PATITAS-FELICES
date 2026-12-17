<button
    type="button"
    class="theme-toggle shrink-0 rounded-full"
    role="switch"
    aria-label="Modo oscuro"
    aria-checked="true"
    x-data="themeToggle"
    x-bind:aria-checked="isDark"
    x-on:pointerdown="press"
    x-on:pointermove="move"
    x-on:pointerup="release"
    x-on:pointercancel="release"
    x-on:click="clic"
>
    <span class="theme-toggle__particles theme-toggle__particles--claro" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span><span></span>
    </span>
    <span class="theme-toggle__particles theme-toggle__particles--oscuro" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span><span></span>
    </span>
    <span class="theme-toggle__thumb" aria-hidden="true">
        <svg class="theme-toggle__moon" viewBox="0 0 24 24" fill="currentColor">
            <path d="M20.1 15.5A8.5 8.5 0 0 1 8.5 3.9 8.5 8.5 0 1 0 20.1 15.5Z" />
        </svg>
        <svg class="theme-toggle__sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
            <circle cx="12" cy="12" r="4" fill="currentColor" stroke="none" />
            <path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42" />
        </svg>
    </span>
</button>
