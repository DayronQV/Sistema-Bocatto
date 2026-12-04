export default function Pagination({ meta, onChange, busy }) {
  if (!meta || meta.last_page < 2) return null;
  return (
    <nav className="catalog-pagination" aria-label="Páginas de resultados">
      <span>
        Página {meta.current_page} de {meta.last_page}
      </span>
      <button
        className="button button-outline"
        disabled={busy || meta.current_page === 1}
        onClick={() => onChange(meta.current_page - 1)}
      >
        Anterior
      </button>
      <button
        className="button button-outline"
        disabled={busy || meta.current_page === meta.last_page}
        onClick={() => onChange(meta.current_page + 1)}
      >
        Siguiente
      </button>
    </nav>
  );
}
