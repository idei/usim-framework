# USIM Theming Guide

## Global Theme Contract

USIM uses a global theme contract based on `data-theme` at document level:

- `html[data-theme]` (`light` | `dark`, effective resolved theme)
- `body[data-theme]`
- `html[data-theme-preference]` (`light` | `dark` | `system`, user preference)
- Allowed preference values: `light`, `dark`, `system` (default: `dark`)

The renderer applies the resolved theme to both `html` and `body` (with an inline `<head>` bootstrap in `usim::app` to avoid FOUC) so CSS and embedded fragments react consistently. When preference is `system`, USIM follows `prefers-color-scheme` dynamically.

## Persisted Theme Source

USIM separates storage by prefix (`v5.2+`):

- `local_*` (e.g. `local_theme`, `local_lang`): persisted in **`localStorage`** across tabs and browser restarts (synced across sibling tabs via the `storage` event).
- `store_*` (e.g. `store_token_crypt`, legacy `store_theme`): persisted in **`sessionStorage`** for strict per-tab session isolation.

USIM resolves the active storage key in this order:

1. `window.USIM_STORAGE_KEY`
2. `sessionStorage['__usim_storage_key__']`
3. Auto-detection in `sessionStorage` (`store_*`)
4. Fallback: `usim`

When hydrating theme, USIM checks `local_theme` in `localStorage` first, falling back to legacy `store_theme` in `sessionStorage`, then the document attribute, and finally `dark`.

## CSS Authoring Rules (Framework)

1. Use semantic tokens from `ui-theme-tokens.css`.
2. Do not hardcode local fragment theme as a source of truth.
3. Fragments should react to global theme selectors:

```css
html[data-theme="light"] .wf,
body[data-theme="light"] .wf {
    /* light overrides */
}
```

4. Keep local selectors (for compatibility) only as optional fallback:

```css
.wf[data-theme="light"],
html[data-theme="light"] .wf,
body[data-theme="light"] .wf {
    /* light overrides */
}
```

## Runtime Theme Updates

Use one event channel for cross-fragment synchronization:

- Event: `usim:theme-changed`
- Payload: `{ theme: "light" | "dark", preference?: "light" | "dark" | "system", source?: string }`

When a screen updates theme, it updates `html/body data-theme` (and `data-theme-preference`) first, refreshes both `<img>` and `<span class="ui-icon-svg">` themed icons, then emits the event.

### Framework Theme API

USIM exposes a global API to prevent theme logic duplication in fragments:

- `window.USIM_THEME.get()` — returns effective resolved theme (`light` | `dark`)
- `window.USIM_THEME.getPreference()` — returns stored preference (`light` | `dark` | `system`)
- `window.USIM_THEME.set(theme, source?)`

Behavior of `set`:

1. Validates and applies theme on `html/body`
2. Persists `store_theme` in the active JSON storage payload
3. Emits `usim:theme-changed`

Recommended fragment toggle:

```javascript
window.USIM_THEME.set('light', 'my-fragment-toggle');
```

## Testing Recommendations

1. Contract test: fragment HTML should not hardcode `data-theme="dark"` at root.
2. Contract test: fragment CSS should include `html[data-theme]` support.
3. E2E/UI test (optional): persisted `store_theme` is applied on first Home render.
