import { useEffect, useRef, useState } from "react";
import Brand from "../components/Brand";
import Icon from "../components/Icon";
import ProductImage from "../components/ProductImage";
import Pagination from "../components/Pagination";
import { categoryEmoji, money, queryString } from "../components/catalog";
import { api } from "../services/api";
import ShopHeader from "../components/ShopHeader";

function ProductDetail({ product, onClose }) {
  const dialog = useRef(null);
  useEffect(() => {
    const element = dialog.current;
    element.showModal();
    return () => element.close();
  }, []);
  return (
    <dialog
      ref={dialog}
      className="product-detail"
      onCancel={onClose}
      aria-labelledby="product-detail-title"
    >
      <button
        className="icon-button detail-close"
        onClick={onClose}
        aria-label="Cerrar detalle"
      >
        <Icon name="close" />
      </button>
      <ProductImage product={product} />
      <div className="detail-copy">
        <span className="eyebrow">{product.category.name}</span>
        <h2 id="product-detail-title">{product.name}</h2>
        <p>
          {product.description ||
            "Preparado para disfrutar en cualquier momento."}
        </p>
        <strong className="product-price">{money(product.price)}</strong>
        <span
          className={`availability ${product.can_order ? "" : "unavailable"}`}
        >
          {product.can_order ? "Disponible" : "No disponible"}
        </span>
        <button className="button button-primary" onClick={onClose}>
          Seguir explorando
        </button>
      </div>
    </dialog>
  );
}

export default function CatalogPage({ tenant, user, navigate, cart }) {
  const Content = user?.role === "customer" ? "section" : "main";
  const [categories, setCategories] = useState([]);
  const [products, setProducts] = useState([]);
  const [meta, setMeta] = useState(null);
  const [filters, setFilters] = useState({
    q: "",
    category_id: "",
    min_price: "",
    max_price: "",
    available: false,
    sort: "name",
  });
  const [page, setPage] = useState(1);
  const [busy, setBusy] = useState(true);
  const [error, setError] = useState("");
  const [detail, setDetail] = useState(null);
  const [menuOpen, setMenuOpen] = useState(false);
  const [retry, setRetry] = useState(0);
  const bocatto = tenant.slug === "bocatto";
  const currentCategory = categories.find(
    (category) => String(category.id) === String(filters.category_id),
  );
  function filter(name, value) {
    setFilters((current) => ({ ...current, [name]: value }));
    setPage(1);
  }
  function reset() {
    setFilters({
      q: "",
      category_id: "",
      min_price: "",
      max_price: "",
      available: false,
      sort: "name",
    });
    setPage(1);
  }

  useEffect(() => {
    const controller = new AbortController();
    api("/catalog/categories", { signal: controller.signal })
      .then(setCategories)
      .catch((err) => {
        if (err.name !== "AbortError")
          setError("No pudimos cargar las categorías. Intenta nuevamente.");
      });
    return () => controller.abort();
  }, [retry]);
  useEffect(() => {
    const controller = new AbortController();
    setBusy(true);
    setError("");
    const timeout = setTimeout(() => {
      const params = {
        ...filters,
        available: filters.available ? 1 : "",
        page,
      };
      api(`/catalog/products?${queryString(params)}`, {
        signal: controller.signal,
        raw: true,
      })
        .then((result) => {
          setProducts(result.data);
          setMeta(result.meta);
        })
        .catch((err) => {
          if (err.name !== "AbortError")
            setError(
              err.status === 422
                ? "Revisa el rango de precios y los filtros seleccionados."
                : "No pudimos cargar el menú. Intenta nuevamente.",
            );
        })
        .finally(() => {
          if (!controller.signal.aborted) setBusy(false);
        });
    }, filters.q || filters.min_price || filters.max_price ? 250 : 0);
    return () => {
      clearTimeout(timeout);
      controller.abort();
    };
  }, [filters, page, retry]);

  async function openProduct(product) {
    try {
      setDetail(await api(`/catalog/products/${product.id}`));
    } catch {
      setError("Este producto ya no está disponible. Actualiza el catálogo.");
    }
  }
  const selectCategory = (id) => {
    filter("category_id", id);
    setMenuOpen(false);
  };

  return (
    <div className="storefront" data-brand={bocatto ? "bocatto" : "generic"}>
      <ShopHeader {...{ tenant, user, navigate, cart }} />
      <div className="menu-searchbar">
        <button
          className="menu-button catalog-mobile-filter"
          onClick={() => setMenuOpen(!menuOpen)}
          aria-expanded={menuOpen}
          aria-controls="catalog-sidebar"
          aria-label="Mostrar categorías"
        >
          <Icon name="grid" />
        </button>
        <label className="catalog-search">
          <Icon name="search" />
          <input
            aria-label="Buscar productos"
            type="search"
            placeholder="Buscar productos..."
            value={filters.q}
            onChange={(event) => filter("q", event.target.value)}
            maxLength={100}
          />
        </label>
      </div>

      {cart.error && (
        <div className="shopping-catalog-alert alert alert-error" role="alert">
          {cart.error}
        </div>
      )}
      <div className="store-layout">
        <aside
          id="catalog-sidebar"
          className={`catalog-sidebar ${menuOpen ? "is-open" : ""}`}
        >
          <h1>Catálogo de productos</h1>
          <p>Explora nuestro menú y encuentra tu próximo antojo.</p>
          <div className="catalog-sidebar-section category-menu">
            <button
              className={!filters.category_id ? "selected" : ""}
              onClick={() => selectCategory("")}
            >
              <Icon name="grid" size={20} />
              Todas las categorías
            </button>
            {categories.map((category) => (
              <button
                key={category.id}
                className={
                  String(filters.category_id) === String(category.id)
                    ? "selected"
                    : ""
                }
                onClick={() => selectCategory(category.id)}
              >
                <span className="category-emoji">
                  {categoryEmoji(category.name)}
                </span>
                {category.name}
                <Icon name="chevron" size={15} />
              </button>
            ))}
          </div>
          <div className="catalog-sidebar-section">
            <h2>
              <Icon name="grid" size={19} />
              Filtros
            </h2>
            <h3>Rango de precio</h3>
            <div className="price-inputs">
              <label>
                Desde
                <input
                  aria-label="Precio mínimo"
                  type="number"
                  min="0"
                  step="0.01"
                  placeholder="$ 0.00"
                  value={filters.min_price}
                  onChange={(event) => filter("min_price", event.target.value)}
                />
              </label>
              <label>
                Hasta
                <input
                  aria-label="Precio máximo"
                  type="number"
                  min="0"
                  step="0.01"
                  placeholder="Sin límite"
                  value={filters.max_price}
                  onChange={(event) => filter("max_price", event.target.value)}
                />
              </label>
            </div>
            <label className="checkbox-label available-filter">
              <input
                type="checkbox"
                checked={filters.available}
                onChange={(event) => filter("available", event.target.checked)}
              />
              Solo disponibles
            </label>
          </div>
          <button
            className="button button-outline clear-filters"
            onClick={reset}
          >
            <Icon name="close" size={16} />
            Limpiar filtros
          </button>
          <p className="catalog-currency">Todos los precios están en USD.</p>
        </aside>
        <Content className="catalog-main">
          <section className={`catalog-hero ${bocatto ? "" : "generic-hero"}`}>
            <div>
              <span className="eyebrow">HECHO PARA DISFRUTAR</span>
              <h2>
                {bocatto
                  ? "¡Tu próximo antojo está aquí!"
                  : `Descubre ${tenant.name}`}
              </h2>
              <p>
                El sabor que te encanta,
                <br />
                recién preparado para ti.
              </p>
              <a href="#menu-products" className="hero-link">
                Explora nuestro menú <Icon name="arrow" size={20} />
              </a>
            </div>
            {bocatto && (
              <img
                src="/brands/bocatto/menu-burger.png"
                alt="Hamburguesa doble de BOCATTO"
              />
            )}
            <span className="hero-decoration" aria-hidden="true" />
          </section>
          <div className="category-cards" aria-label="Categorías del menú">
            {categories.map((category) => (
              <button
                key={category.id}
                className={
                  String(filters.category_id) === String(category.id)
                    ? "selected"
                    : ""
                }
                onClick={() => selectCategory(category.id)}
              >
                <span>{categoryEmoji(category.name)}</span>
                <div>
                  <strong>{category.name}</strong>
                  <small>
                    {category.products_count}{" "}
                    {category.products_count === 1 ? "producto" : "productos"}
                  </small>
                </div>
              </button>
            ))}
          </div>
          <section
            id="menu-products"
            className="catalog-products-section"
            aria-busy={busy}
          >
            <header className="catalog-results-heading">
              <div>
                <span className="heading-food" aria-hidden="true">
                  {currentCategory ? categoryEmoji(currentCategory.name) : "🍽️"}
                </span>
                <div>
                  <h2>
                    {currentCategory?.name ||
                      (filters.q ? "Resultados de búsqueda" : "Nuestro menú")}
                  </h2>
                  <p>
                    {currentCategory
                      ? "Preparados con ingredientes y mucho sabor."
                      : "Elige algo delicioso para hoy."}
                  </p>
                </div>
              </div>
              <div className="catalog-order">
                <span className="count-pill" role="status">
                  {meta?.total ?? 0} productos
                </span>
                <label>
                  Ordenar por:
                  <select
                    aria-label="Ordenar productos"
                    value={filters.sort}
                    onChange={(event) => filter("sort", event.target.value)}
                  >
                    <option value="name">Nombre</option>
                    <option value="price_asc">Menor precio</option>
                    <option value="price_desc">Mayor precio</option>
                    <option value="recent">Más recientes</option>
                  </select>
                </label>
              </div>
            </header>
            {error && (
              <div className="alert alert-error" role="alert">
                {error}
                <button onClick={() => setRetry((value) => value + 1)}>
                  Reintentar
                </button>
              </div>
            )}
            {busy ? (
              <div className="catalog-loading" role="status">
                <span className="loader" />
                Preparando nuestro menú…
              </div>
            ) : !error && products.length === 0 ? (
              <div className="catalog-empty">
                <Icon name="search" size={40} />
                <h3>No encontramos productos</h3>
                <p>Prueba con otra categoría o cambia los filtros.</p>
                <button className="button button-outline" onClick={reset}>
                  Ver todo el menú
                </button>
              </div>
            ) : (
              !error && (
                <div className="product-grid">
                  {products.map((product) => (
                    <article
                      key={product.id}
                      className={`product-card ${product.can_order ? "" : "not-available"}`}
                    >
                      <div className="product-photo">
                        <ProductImage product={product} />
                        <span
                          className={`product-status ${product.can_order ? "" : "unavailable"}`}
                        >
                          {product.can_order ? "Disponible" : "No disponible"}
                        </span>
                      </div>
                      <div className="product-card-copy">
                        <span className="product-category">
                          {product.category.name}
                        </span>
                        <h3>
                          <button
                            className="product-detail-link"
                            onClick={() => openProduct(product)}
                          >
                            {product.name}
                          </button>
                        </h3>
                        <p>
                          {product.description ||
                            "Todo el sabor de nuestro negocio."}
                        </p>
                        <div className="product-card-footer">
                          <strong className="product-price">
                            {money(product.price)}
                          </strong>
                          <button
                            className="button button-primary"
                            disabled={
                              !product.can_order ||
                              (cart.allowed && (cart.busy || cart.loading))
                            }
                            onClick={() =>
                              cart.allowed
                                ? cart.add(product.id).catch(() => {})
                                : openProduct(product)
                            }
                          >
                            {product.can_order
                              ? cart.allowed
                                ? "Agregar"
                                : "Ver producto"
                              : "No disponible"}
                            {product.can_order && (
                              <Icon name="arrow" size={16} />
                            )}
                          </button>
                        </div>
                      </div>
                    </article>
                  ))}
                </div>
              )
            )}
            <Pagination
              meta={error ? null : meta}
              busy={busy}
              onChange={setPage}
            />
          </section>
          <footer className="catalog-footer">
            <Brand tenant={tenant} />
            <span>Buen sabor, buenos momentos.</span>
          </footer>
        </Content>
      </div>
      {detail && (
        <ProductDetail product={detail} onClose={() => setDetail(null)} />
      )}
    </div>
  );
}
