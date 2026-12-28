const FAVICON_MIME_TYPES: Record<string, string> = {
    svg: 'image/svg+xml',
    png: 'image/png',
    ico: 'image/x-icon',
    jpg: 'image/jpeg',
    jpeg: 'image/jpeg',
    gif: 'image/gif',
    webp: 'image/webp',
};

export const faviconMimeType = (url: string): string | undefined => {
    const extension = url.split(/[?#]/)[0].split('.').pop()?.toLowerCase() ?? '';
    return FAVICON_MIME_TYPES[extension];
};
