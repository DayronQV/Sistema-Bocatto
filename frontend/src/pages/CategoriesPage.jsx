import { useEffect, useState } from "react";
import Field from "../components/Field";
import Icon from "../components/Icon";
import { categoryEmoji } from "../components/catalog";
import { api } from "../services/api";

export default function CategoriesPage() {
  const [categories, setCategories] = useState([]);
  const [editing, setEditing] = useState(null);
  const [name, setName] = useState("");
  const [active, setActive] = useState(true);
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [revision, setRevision] = useState(0);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    api("/admin/categories", { signal: controller.signal })
      .then(setCategories)
      .catch((err) => {
        if (err.name !== "AbortError")
          setError("No pudimos cargar las categorías.");
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [revision]);
  function clear() {
    setEditing(null);
    setName("");
    setActive(true);
    setErrors({});
  }
  function edit(category) {
    setEditing(category.id);
    setName(category.name);
    setActive(category.is_active);
    setErrors({});
    setMessage("");
    window.scrollTo({ top: 0, behavior: "smooth" });
  }
  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setErrors({});
    setMessage("");
    try {
      await api(
        editing ? `/admin/categories/${editing}` : "/admin/categories",
        {
          method: editing ? "PATCH" : "POST",
          data: { name, is_active: active },
        },
      );
      setMessage(
        editing
          ? "Categoría actualizada."
          : "Categoría creada. Ya puedes agregar productos.",
      );
      clear();
      setRevision((value) => value + 1);
    } catch (err) {
      setErrors(err.errors || {});
      setError(
        err.status === 422 ? "Revisa los datos señalados." : err.message,
      );
    } finally {
      setBusy(false);
    }
  }
  async function toggle(category) {
    setBusy(true);
    setError("");
    setMessage("");
    try {
      await api(`/admin/categories/${category.id}`, {
        method: "PATCH",
        data: { is_active: !category.is_active },
      });
      setMessage(
        category.is_active
          ? "Categoría desactivada. Sus productos ya no aparecen en el catálogo."
          : "Categoría activada.",
      );
      setRevision((value) => value + 1);
      if (editing === category.id) clear();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  }
  return (
    <>
      <div className="admin-breadcrumb">
        <Icon name="home" size={18} />
        <Icon name="chevron" size={13} />
        <span>Categorías</span>
      </div>
      <header className="catalog-admin-heading">
        <span className="heading-icon">
          <Icon name="grid" size={34} />
        </span>
        <div>
          <h1>Categorías del menú</h1>
          <p>Organiza los productos de tu negocio.</p>
        </div>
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
      <div className="categories-admin-layout">
        <section className="surface category-editor">
          <h2>
            <Icon name="plus" />
            {editing ? "Editar categoría" : "Nueva categoría"}
          </h2>
          <form className="stack-form" onSubmit={submit} aria-busy={busy}>
            <Field
              name="name"
              label="Nombre de la categoría"
              required
              maxLength={100}
              placeholder="Ej. Hamburguesas"
              value={name}
              onChange={(event) => setName(event.target.value)}
              error={errors.name}
            />
            <label className="switch-label">
              <input
                type="checkbox"
                className="switch-input"
                checked={active}
                onChange={(event) => setActive(event.target.checked)}
              />
              Categoría activa
            </label>
            <p className="form-hint">
              Si la desactivas, sus productos dejarán de mostrarse en el
              catálogo. Los datos se conservarán.
            </p>
            <button className="button button-primary" disabled={busy}>
              <Icon name="save" size={19} />
              {busy
                ? "Guardando…"
                : editing
                  ? "Guardar cambios"
                  : "Crear categoría"}
            </button>
            {editing && (
              <button
                className="button button-outline"
                type="button"
                onClick={clear}
                disabled={busy}
              >
                Cancelar edición
              </button>
            )}
          </form>
        </section>
        <section className="surface category-list-surface">
          <header className="list-surface-heading">
            <h2>Tus categorías</h2>
            <span className="count-pill">{categories.length} categorías</span>
          </header>
          {loading ? (
            <div className="catalog-loading">Cargando categorías…</div>
          ) : categories.length === 0 ? (
            <div className="catalog-empty">
              <Icon name="grid" size={40} />
              <h3>Tu menú empieza aquí</h3>
              <p>Crea la primera categoría para organizar tus productos.</p>
            </div>
          ) : (
            <ul className="category-admin-list">
              {categories.map((category) => (
                <li key={category.id}>
                  <span className="category-tile">
                    {categoryEmoji(category.name)}
                  </span>
                  <div>
                    <strong>{category.name}</strong>
                    <small>
                      {category.products_count} productos ·{" "}
                      {category.is_active ? "Activa" : "Inactiva"}
                    </small>
                  </div>
                  <button
                    className="icon-button"
                    aria-label={`Editar ${category.name}`}
                    onClick={() => edit(category)}
                    disabled={busy}
                  >
                    <Icon name="edit" size={20} />
                  </button>
                  <button
                    className="button button-outline small-button"
                    onClick={() => toggle(category)}
                    disabled={busy}
                  >
                    {category.is_active ? "Desactivar" : "Activar"}
                  </button>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  );
}
