import { useEffect, useState } from "react";
import Icon from "../components/Icon";
import ProductImage from "../components/ProductImage";
import Pagination from "../components/Pagination";
import { money, queryString } from "../components/catalog";
import { api } from "../services/api";

export default function ProductsPage({ navigate }) {
  const [products, setProducts] = useState([]),
    [categories, setCategories] = useState([]),
    [meta, setMeta] = useState(null);
  const [filters, setFilters] = useState({
    q: "",
    category_id: "",
    active: "",
    sort: "recent",
  });
  const [page, setPage] = useState(1),
    [revision, setRevision] = useState(0),
    [loading, setLoading] = useState(true),
    [busy, setBusy] = useState(null);
  const [error, setError] = useState(""),
    [message, setMessage] = useState(
      new URLSearchParams(window.location.search).has("guardado")
        ? "Producto guardado correctamente."
        : "",
    );
  function filter(key, value) {
    setFilters((current) => ({ ...current, [key]: value }));
    setPage(1);
  }
  useEffect(() => {
    const controller = new AbortController();
    api("/admin/categories", { signal: controller.signal })
      .then(setCategories)
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      });
    return () => controller.abort();
  }, []);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    const timeout = setTimeout(
      () =>
        api(`/admin/products?${queryString({ ...filters, page })}`, {
          signal: controller.signal,
          raw: true,
        })
          .then((result) => {
            setProducts(result.data);
            setMeta(result.meta);
          })
          .catch((err) => {
            if (err.name !== "AbortError")
              setError("No pudimos cargar los productos.");
          })
          .finally(() => {
            if (!controller.signal.aborted) setLoading(false);
          }),
      // Solo se espera al escribir una búsqueda; abrir la pantalla o cambiar un filtro consulta de inmediato.
      filters.q ? 220 : 0,
    );
    return () => {
      clearTimeout(timeout);
      controller.abort();
    };
  }, [filters, page, revision]);
  async function toggle(product, key) {
    setBusy(product.id);
    setError("");
    setMessage("");
    try {
      await api(`/admin/products/${product.id}`, {
        method: "PATCH",
        data: { [key]: !product[key] },
      });
      setRevision((value) => value + 1);
      setMessage(
        key === "is_active"
          ? product.is_active
            ? "Producto retirado del catálogo. Sus datos se conservan."
            : "Producto activado."
          : "Disponibilidad actualizada.",
      );
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }
  return (
    <>
      <div className="admin-breadcrumb">
        <Icon name="home" size={18} />
        <Icon name="chevron" size={13} />
        <span>Productos</span>
      </div>
      <header className="catalog-admin-heading heading-with-action">
        <span className="heading-icon">
          <Icon name="burger" size={35} />
        </span>
        <div>
          <h1>Tus productos</h1>
          <p>Todo el sabor de tu negocio, en un solo lugar.</p>
        </div>
        <button
          className="button button-primary"
          onClick={() => navigate("/admin/productos/nuevo")}
        >
          <Icon name="plus" size={20} />
          Registrar producto
        </button>
      </header>
      {message && (
        <div className="alert alert-success" role="status">
          {message}
        </div>
      )}
      {error && (
        <div className="alert alert-error" role="alert">
          {error}
        </div>
      )}
      <section className="surface products-admin-surface">
        <div className="products-toolbar">
          <label className="catalog-search">
            <Icon name="search" size={20} />
            <input
              type="search"
              aria-label="Buscar productos del negocio"
              placeholder="Buscar un producto…"
              value={filters.q}
              onChange={(event) => filter("q", event.target.value)}
              maxLength={100}
            />
          </label>
          <select
            aria-label="Filtrar por categoría"
            value={filters.category_id}
            onChange={(event) => filter("category_id", event.target.value)}
          >
            <option value="">Todas las categorías</option>
            {categories.map((category) => (
              <option key={category.id} value={category.id}>
                {category.name}
              </option>
            ))}
          </select>
          <select
            aria-label="Filtrar por estado"
            value={filters.active}
            onChange={(event) => filter("active", event.target.value)}
          >
            <option value="">Todos los estados</option>
            <option value="1">Activos</option>
            <option value="0">Inactivos</option>
          </select>
        </div>
        <header className="list-surface-heading">
          <h2>Listado de productos</h2>
          <span className="count-pill">{meta?.total ?? 0} productos</span>
        </header>
        {loading ? (
          <div className="catalog-loading" role="status">
            Cargando productos…
          </div>
        ) : products.length === 0 ? (
          <div className="catalog-empty">
            <Icon name="burger" size={45} />
            <h3>No hay productos para mostrar</h3>
            <p>Registra un producto o cambia los filtros.</p>
          </div>
        ) : (
          <div className="table-scroll">
            <table className="menu-admin-table">
              <thead>
                <tr>
                  <th>Producto</th>
                  <th>Categoría</th>
                  <th>Precio</th>
                  <th>Disponibilidad</th>
                  <th>Estado</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {products.map((product) => (
                  <tr key={product.id}>
                    <td>
                      <div className="table-product">
                        <ProductImage product={product} />
                        <strong>{product.name}</strong>
                      </div>
                    </td>
                    <td>
                      {product.category.name}
                      {!product.category.is_active && (
                        <small className="text-muted">Categoría inactiva</small>
                      )}
                    </td>
                    <td>
                      <strong className="table-price">
                        {money(product.price)}
                      </strong>
                    </td>
                    <td>
                      <label className="switch-label compact-switch">
                        <input
                          className="switch-input"
                          type="checkbox"
                          aria-label={`Disponibilidad de ${product.name}`}
                          checked={product.is_available}
                          disabled={busy === product.id}
                          onChange={() => toggle(product, "is_available")}
                        />
                        <span>
                          {product.is_available
                            ? "Disponible"
                            : "No disponible"}
                        </span>
                      </label>
                    </td>
                    <td>
                      <span
                        className={`state-pill ${product.is_active ? "" : "inactive"}`}
                      >
                        {product.is_active ? "Activo" : "Inactivo"}
                      </span>
                    </td>
                    <td>
                      <div className="row-actions">
                        <button
                          className="icon-button"
                          aria-label={`Editar ${product.name}`}
                          title="Editar producto"
                          onClick={() =>
                            navigate(`/admin/productos/${product.id}/editar`)
                          }
                          disabled={busy === product.id}
                        >
                          <Icon name="edit" size={19} />
                        </button>
                        <button
                          className="button button-outline small-button"
                          disabled={busy === product.id}
                          onClick={() => toggle(product, "is_active")}
                        >
                          {product.is_active ? "Desactivar" : "Activar"}
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={meta} busy={loading} onChange={setPage} />
      </section>
    </>
  );
}
