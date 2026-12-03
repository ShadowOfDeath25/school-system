export function extractDownloadFilename(contentDisposition, fallback) {
    if (!contentDisposition) {
        return fallback;
    }

    const utf8Match = contentDisposition.match(/filename\*\s*=\s*[^']*''([^;]+)/i);
    if (utf8Match?.[1]) {
        const raw = utf8Match[1].trim().replace(/^["']|["']$/g, '');
        try {
            return decodeURIComponent(raw);
        } catch {
            return raw;
        }
    }

    const asciiMatch = contentDisposition.match(/filename\s*=\s*(?:"([^"]+)"|([^;\s]+))/i);
    const matched = asciiMatch?.[1] || asciiMatch?.[2];

    return matched ? matched.trim() : fallback;
}
