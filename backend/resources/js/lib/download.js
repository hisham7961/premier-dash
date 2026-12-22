/*
 * Getting a finished export out of the API and onto the reader's disk.
 *
 * The file is never a link the browser can follow on its own: a download goes through the
 * API client so the bearer token travels with it, and the server checks the token, the
 * owner and the expiry before a byte is sent. So the bytes arrive here, in this tab, and
 * this is what turns them into a saved file.
 *
 * The filename comes from Content-Disposition when the server set one. A server-chosen name
 * says what the file is — the report, the date, the format — where a name invented in the
 * browser would only repeat what the browser already knew.
 */

/** The token at the end of a download URL, or null when the export has not finished. */
export function tokenOf(url) {
    if (typeof url !== 'string' || url === '') return null;
    const token = url.split('/').pop();
    return token === '' ? null : token;
}

/**
 * The name the server gave the file, falling back to one built from the record.
 *
 * A name in Arabic arrives twice: in full, and spelled in Latin letters for a client that cannot
 * read the first. The full one is the name.
 */
export function filenameFrom(disposition, fallback) {
    const said = disposition ?? '';
    const match = /filename\*=(?:UTF-8'')"?([^";]+)"?/i.exec(said) ?? /filename="?([^";]+)"?/i.exec(said);
    if (!match) return fallback;
    try {
        return decodeURIComponent(match[1]);
    } catch {
        return match[1];
    }
}

/**
 * Saves a fetched response as a file.
 *
 * The object URL is revoked immediately after the click: the blob is a copy of figures
 * somebody was entitled to at the time, and leaving it reachable for the life of the tab
 * is leaving it reachable for whoever uses the machine next.
 */
export async function saveResponse(response, fallbackName) {
    const blob = await response.blob();
    const name = filenameFrom(response.headers?.get?.('content-disposition'), fallbackName);
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');

    anchor.href = url;
    anchor.download = name;
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    URL.revokeObjectURL(url);

    return name;
}
