const apiBaseUrl = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/$/, '');

export async function getPlatformStatus(signal) {
    const response = await fetch(`${apiBaseUrl}/status`, {
        headers: { Accept: 'application/json' },
        signal,
    });

    if (!response.ok) {
        throw new Error('No se pudo consultar el estado de la plataforma.');
    }

    const { data } = await response.json();

    if (data?.status !== 'ok' || typeof data.message !== 'string') {
        throw new Error('La respuesta de la plataforma no es válida.');
    }

    return data;
}
