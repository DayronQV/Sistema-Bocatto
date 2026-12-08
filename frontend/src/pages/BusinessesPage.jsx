import { useEffect, useRef, useState } from "react";
import Field from "../components/Field";
import Icon from "../components/Icon";
import SecureImage from "../components/SecureImage";
import { api } from "../services/api";

const baseDomain = import.meta.env.VITE_TENANCY_BASE_DOMAIN || "localhost";

// Convierte el nombre en un código de subdominio válido (minúsculas, números y guiones).
function slugify(text) {
  return text
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "")
    .slice(0, 63);
}

function BusinessLogo({ business, size = 40 }) {
  return business.logo_url ? (
    <SecureImage
      className="business-thumb"
      src={business.logo_url}
      alt={`Logo de ${business.name}`}
      width={size}
      height={size}
      loading="lazy"
    />
  ) : (
    <span
      className="business-thumb business-thumb-empty"
      style={{ width: size, height: size }}
      aria-hidden="true"
    >
      {business.name.trim().charAt(0).toUpperCase()}
    </span>
  );
}

function BusinessDialog({ business, onClose, onSaved }) {
  const dialog = useRef(null);
  const fileInput = useRef(null);
  const editing = Boolean(business);
  const [values, setValues] = useState({
    name: business?.name || "",
    slug: business?.slug || "",
    tax_id: business?.tax_id || "",
    contact_email: business?.contact_email || "",
    contact_phone: business?.contact_phone || "",
    address: business?.address || "",
    city: business?.city || "",
    is_active: business?.is_active ?? true,
    admin_name: "",
    admin_email: "",
    admin_password: "",
    admin_password_confirmation: "",
  });
  const [slugTouched, setSlugTouched] = useState(editing);
  const [file, setFile] = useState(null);
  const [preview, setPreview] = useState(null);
  const [removeLogo, setRemoveLogo] = useState(false);
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    const element = dialog.current;
    element.showModal();
    return () => element.close();
  }, []);
  useEffect(() => {
    if (!file) return undefined;
    const url = URL.createObjectURL(file);
    setPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [file]);

  function update(event) {
    const { name, type, checked, value } = event.target;
    setValues((current) => {
      const next = { ...current, [name]: type === "checkbox" ? checked : value };
      if (name === "name" && !slugTouched) next.slug = slugify(value);
      return next;
    });
  }
  function pickFile(image) {
    if (!image) return;
    if (!["image/png", "image/jpeg", "image/webp"].includes(image.type)) {
      setErrors((current) => ({ ...current, logo: ["Selecciona una imagen PNG, JPG o WEBP."] }));
    } else if (image.size > 2 * 1024 * 1024) {
      setErrors((current) => ({ ...current, logo: ["El logo no debe superar 2 MB."] }));
    } else {
      setFile(image);
      setRemoveLogo(false);
      setErrors((current) => ({ ...current, logo: null }));
    }
    if (fileInput.current) fileInput.current.value = "";
  }

  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    setMessage("");
    const data = new FormData();
    ["name", "tax_id", "contact_email", "contact_phone", "address", "city"].forEach(
      (field) => data.append(field, values[field]),
    );
    if (editing) {
      data.append("is_active", values.is_active ? "1" : "0");
      if (removeLogo && !file) data.append("remove_logo", "1");
      // PHP recibe los archivos por POST; Laravel interpreta el cambio mediante _method.
      data.append("_method", "PATCH");
    } else {
      data.append("slug", values.slug);
      ["admin_name", "admin_email", "admin_password", "admin_password_confirmation"].forEach(
        (field) => data.append(field, values[field]),
      );
    }
    if (file) data.append("logo", file);
    try {
      const saved = await api(
        editing ? `/platform/businesses/${business.id}` : "/platform/businesses",
        { method: "POST", data },
      );
      onSaved(saved, editing);
    } catch (error) {
      setErrors(error.errors || {});
      setMessage(
        error.status === 422
          ? "Revisa los datos señalados e intenta nuevamente."
          : error.message,
      );
    } finally {
      setBusy(false);
    }
  }

  const shownLogo = preview || (!removeLogo ? business?.logo_url : null);
  const props = (name, extra = {}) => ({
    name,
    value: values[name],
    onChange: update,
    error: errors[name],
    ...extra,
  });

  return (
    <dialog
      ref={dialog}
      className="user-dialog business-dialog"
      onCancel={(event) => {
        if (busy) event.preventDefault();
        else onClose();
      }}
      aria-labelledby="business-dialog-title"
    >
      <header className="dialog-heading">
        <div>
          <span className="eyebrow">PLATAFORMA</span>
          <h2 id="business-dialog-title">
            {editing ? "Editar negocio" : "Registrar negocio"}
          </h2>
        </div>
        <button type="button" className="icon-button" aria-label="Cerrar formulario" onClick={onClose} disabled={busy}>
          <Icon name="close" />
        </button>
      </header>
      <form className="stack-form" onSubmit={submit} aria-busy={busy}>
        {message && (
          <div role="alert" className="alert alert-error">
            {message}
          </div>
        )}
        <section className="business-section" aria-labelledby="business-data-title">
          <h3 id="business-data-title">Datos del negocio</h3>
          <div className="business-logo-field">
            <div className="business-logo-preview">
              {shownLogo ? (
                <SecureImage src={shownLogo} alt="Vista previa del logo" />
              ) : (
                <Icon name="photo" size={34} />
              )}
            </div>
            <div>
              <strong>Logo del negocio</strong>
              <small id="logo-rules">PNG, JPG o WEBP · de 64 a 2048 px · máximo 2 MB</small>
              <div className="business-logo-actions">
                <input
                  ref={fileInput}
                  id="business-logo"
                  className="visually-hidden"
                  type="file"
                  accept="image/png,image/jpeg,image/webp"
                  aria-describedby="logo-rules"
                  onChange={(event) => pickFile(event.target.files?.[0])}
                />
                <label htmlFor="business-logo" className="button button-quiet">
                  <Icon name="upload" size={17} /> {shownLogo ? "Cambiar logo" : "Subir logo"}
                </label>
                {shownLogo && (
                  <button
                    type="button"
                    className="button button-quiet"
                    onClick={() => {
                      setFile(null);
                      setPreview(null);
                      setRemoveLogo(true);
                    }}
                  >
                    <Icon name="trash" size={17} /> Quitar
                  </button>
                )}
              </div>
              {errors.logo && (
                <p role="alert" className="field-error">
                  {Array.isArray(errors.logo) ? errors.logo[0] : errors.logo}
                </p>
              )}
            </div>
          </div>
          <div className="business-grid">
            <Field label="Nombre comercial" required maxLength={150} autoFocus {...props("name")} />
            <div>
              <Field
                label="Código (subdominio)"
                required
                maxLength={63}
                disabled={editing}
                autoComplete="off"
                {...props("slug", {
                  onChange: (event) => {
                    setSlugTouched(true);
                    update(event);
                  },
                })}
              />
              <p className="form-hint business-domain">
                {values.slug || "codigo"}.{baseDomain}
                {editing && " · no se puede cambiar"}
              </p>
            </div>
            <Field label="RUC / identificación fiscal" maxLength={30} {...props("tax_id")} />
            <Field label="Ciudad" maxLength={100} {...props("city")} />
            <Field label="Correo de contacto" type="email" maxLength={254} {...props("contact_email")} />
            <Field label="Teléfono" type="tel" maxLength={30} {...props("contact_phone")} />
            <div className="business-wide">
              <Field label="Dirección" maxLength={255} {...props("address")} />
            </div>
          </div>
          {editing && (
            <label className="checkbox-label">
              <input name="is_active" type="checkbox" checked={values.is_active} onChange={update} /> Negocio activo
              (si lo desactivas, su personal y sus clientes no podrán entrar)
            </label>
          )}
        </section>
        {!editing && (
          <section className="business-section" aria-labelledby="business-admin-title">
            <h3 id="business-admin-title">Administrador del negocio</h3>
            <p className="form-hint">
              Será la primera cuenta del negocio; desde ella creará a su equipo y su catálogo.
            </p>
            <div className="business-grid">
              <Field label="Nombre completo" required maxLength={150} autoComplete="off" {...props("admin_name")} />
              <Field label="Correo electrónico" type="email" required maxLength={254} autoComplete="off" {...props("admin_email")} />
              <Field label="Contraseña inicial" type="password" required minLength={8} autoComplete="new-password" {...props("admin_password")} />
              <Field label="Confirma la contraseña" type="password" required autoComplete="new-password" {...props("admin_password_confirmation")} />
            </div>
          </section>
        )}
        <footer className="dialog-actions">
          <button type="button" className="button button-quiet" onClick={onClose} disabled={busy}>
            Cancelar
          </button>
          <button className="button button-primary" disabled={busy}>
            {busy ? "Guardando…" : editing ? "Guardar cambios" : "Registrar negocio"}
          </button>
        </footer>
      </form>
    </dialog>
  );
}

export default function BusinessesPage() {
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [query, setQuery] = useState("");
  const [status, setStatus] = useState("");
  const [result, setResult] = useState(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [modal, setModal] = useState(null);
  const [refresh, setRefresh] = useState(0);
  const [busyId, setBusyId] = useState(null);

  // La búsqueda espera un instante para no consultar con cada tecla.
  useEffect(() => {
    const timer = setTimeout(() => {
      setQuery(search.trim());
      setPage(1);
    }, 300);
    return () => clearTimeout(timer);
  }, [search]);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    const params = new URLSearchParams({ page });
    if (query) params.set("search", query);
    if (status) params.set("status", status);
    api(`/platform/businesses?${params}`, { raw: true, signal: controller.signal })
      .then(setResult)
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [page, query, status, refresh]);

  async function toggle(business) {
    setBusyId(business.id);
    setError("");
    setMessage("");
    try {
      await api(`/platform/businesses/${business.id}`, {
        method: "PATCH",
        data: { name: business.name, is_active: !business.is_active },
      });
      setMessage(
        business.is_active
          ? `${business.name} quedó suspendido: su personal y sus clientes no pueden entrar.`
          : `${business.name} volvió a estar activo.`,
      );
      setRefresh((value) => value + 1);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusyId(null);
    }
  }

  const summary = result?.summary || { total: 0, active: 0, suspended: 0 };
  const businesses = result?.data || [];
  const filtering = Boolean(query || status);

  return (
    <>
      <div className="page-heading page-heading-actions">
        <div>
          <span className="eyebrow">PLATAFORMA</span>
          <h1>Negocios</h1>
          <p>Registra los negocios que usan BOCATTO, sube su logo y controla si están activos.</p>
        </div>
        <button className="button button-primary" onClick={() => setModal({ business: null })}>
          <Icon name="plus" size={19} /> Registrar negocio
        </button>
      </div>
      <div className="platform-stats">
        {[
          ["Negocios registrados", summary.total],
          ["Activos", summary.active],
          ["Suspendidos", summary.suspended],
        ].map(([label, value]) => (
          <div key={label} className="platform-stat">
            <span>{label}</span>
            <strong>{value}</strong>
          </div>
        ))}
      </div>
      {message && (
        <div role="status" className="alert alert-success">
          {message}
        </div>
      )}
      {error && (
        <div role="alert" className="alert alert-error">
          {error}
        </div>
      )}
      <section className="surface users-surface">
        <div className="platform-filters">
          <label className="platform-search">
            <Icon name="search" size={18} />
            <input
              type="search"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
              placeholder="Buscar por nombre, código o ciudad…"
              aria-label="Buscar negocios"
            />
          </label>
          <select
            value={status}
            onChange={(event) => {
              setStatus(event.target.value);
              setPage(1);
            }}
            aria-label="Filtrar por estado"
          >
            <option value="">Todos los estados</option>
            <option value="active">Activos</option>
            <option value="suspended">Suspendidos</option>
          </select>
        </div>
        {loading && !result ? (
          <p role="status" className="empty-state">
            Cargando negocios…
          </p>
        ) : !businesses.length ? (
          <div className="empty-state">
            <div className="empty-icon">
              <Icon name="home" size={36} />
            </div>
            <h3>{filtering ? "No encontramos negocios" : "Aún no hay negocios"}</h3>
            <p>
              {filtering
                ? "Prueba con otro nombre o cambia el filtro."
                : "Registra el primero para que su dueño pueda entrar a administrarlo."}
            </p>
            {!filtering && (
              <button className="button button-quiet" onClick={() => setModal({ business: null })}>
                Registrar negocio <Icon name="arrow" size={18} />
              </button>
            )}
          </div>
        ) : (
          <>
            <div className="table-scroll" aria-busy={loading}>
              <table>
                <thead>
                  <tr>
                    <th>Negocio</th>
                    <th>Administrador</th>
                    <th>Contacto</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {businesses.map((business) => (
                    <tr key={business.id}>
                      <td>
                        <div className="business-cell">
                          <BusinessLogo business={business} />
                          <div>
                            <strong>{business.name}</strong>
                            <small>{business.domain}</small>
                          </div>
                        </div>
                      </td>
                      <td>
                        {business.owner ? (
                          <div className="business-cell-text">
                            <strong>{business.owner.name}</strong>
                            <small>{business.owner.email}</small>
                          </div>
                        ) : (
                          <span className="form-hint">Sin administrador</span>
                        )}
                      </td>
                      <td>
                        <div className="business-cell-text">
                          <span>{business.contact_phone || "—"}</span>
                          <small>{business.city || business.contact_email || ""}</small>
                        </div>
                      </td>
                      <td>
                        <span className={`badge ${business.is_active ? "badge-active" : "badge-inactive"}`}>
                          {business.is_active ? "Activo" : "Suspendido"}
                        </span>
                      </td>
                      <td>
                        <div className="table-actions">
                          <button onClick={() => setModal({ business })}>Editar</button>
                          <button disabled={busyId === business.id} onClick={() => toggle(business)}>
                            {busyId === business.id ? "Guardando…" : business.is_active ? "Suspender" : "Reactivar"}
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="pagination">
              <span>
                Página {result.meta.current_page} de {result.meta.last_page} · {result.meta.total} negocios
              </span>
              <div>
                <button className="button button-quiet" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                  Anterior
                </button>
                <button
                  className="button button-quiet"
                  disabled={page >= result.meta.last_page}
                  onClick={() => setPage(page + 1)}
                >
                  Siguiente
                </button>
              </div>
            </div>
          </>
        )}
      </section>
      {modal && (
        <BusinessDialog
          business={modal.business}
          onClose={() => setModal(null)}
          onSaved={(saved, wasEditing) => {
            setModal(null);
            setMessage(
              wasEditing
                ? `Los datos de ${saved.name} se actualizaron.`
                : `${saved.name} quedó registrado. Su administrador ya puede entrar desde ${window.location.origin} con su correo y contraseña.`,
            );
            setRefresh((value) => value + 1);
          }}
        />
      )}
    </>
  );
}
