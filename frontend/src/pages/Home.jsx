import { useEffect, useState } from 'react';
import { getPlatformStatus } from '../services/api';

export default function Home() {
    const [message, setMessage] = useState('Cargando información de la plataforma…');
    const [hasError, setHasError] = useState(false);

    useEffect(() => {
        const controller = new AbortController();

        getPlatformStatus(controller.signal)
            .then((data) => setMessage(data.message))
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    setHasError(true);
                    setMessage('No pudimos cargar la información. Intenta nuevamente en unos momentos.');
                }
            });

        return () => controller.abort();
    }, []);

    return (
        <>
            <main className="flex min-h-screen items-center justify-center bg-stone-50 px-6 py-16 text-stone-900">
                <section className="w-full max-w-2xl rounded-3xl border border-stone-200 bg-white p-8 shadow-sm sm:p-12">
                    <p className="text-sm font-semibold tracking-widest text-orange-700">SISTEMA-BOCATTO</p>
                    <h1 className="mt-5 text-3xl font-semibold leading-tight sm:text-4xl">
                        Cada negocio, su propia tienda.
                    </h1>
                    <p className="mt-5 text-lg leading-relaxed text-stone-600">
                        Una plataforma de pedidos en línea para negocios de comida rápida.
                        Cada local tendrá su catálogo, sus clientes y sus pedidos.
                    </p>
                    <p role={hasError ? 'alert' : 'status'} className="mt-8 rounded-2xl bg-orange-50 p-4 leading-relaxed text-orange-900">
                        {message}
                    </p>
                </section>
            </main>
        </>
    );
}
