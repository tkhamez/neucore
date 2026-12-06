interface ImportMetaEnv {
    readonly BASE_URL: string;
    readonly VITE_BACKEND_HOST?: string;
    readonly VITE_EVE_IMAGE_SERVER?: string;
}

interface ImportMeta {
    readonly env: ImportMetaEnv;
}
