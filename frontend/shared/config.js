// Resolves the same-origin PHP API base from this module's URL.
// Change "../../api/" if the PHP API lives at a different path in an environment.
export const API_BASE = new URL('../../api/', import.meta.url).pathname.replace(/\/$/, '');
