import { useEffect, useRef, useState } from "react";
import Field from "../components/Field";
import Icon from "../components/Icon";
import { api, getWorkers } from "../services/api";

function WorkerDialog({ worker, onClose, onSaved }) {
  const dialog = useRef(null);
  const [values, setValues] = useState({
    name: worker?.name || "",
    email: worker?.email || "",
    is_active: worker?.is_active ?? true,
    password: "",
    password_confirmation: "",
  });
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    const element = dialog.current;
    element.showModal();
    return () => element.close();
  }, []);
  const update = (event) =>
    setValues({
      ...values,
      [event.target.name]:
        event.target.type === "checkbox"
          ? event.target.checked
          : event.target.value,
    });

  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    setMessage("");
    try {
      const data = worker
        ? {
            name: values.name,
            email: values.email,
            is_active: values.is_active,
          }
        : {
            name: values.name,
            email: values.email,
            password: values.password,
            password_confirmation: values.password_confirmation,
          };
      await api(worker ? `/workers/${worker.id}` : "/workers", {
        method: worker ? "PATCH" : "POST",
        data,
      });
      onSaved(
        worker
          ? "Los datos del trabajador se actualizaron."
          : "Trabajador creado. Entrega sus credenciales por un canal seguro.",
      );
    } catch (error) {
      setErrors(error.errors || {});
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <dialog
      ref={dialog}
      className="worker-dialog"
      onCancel={(event) => {
        if (busy) event.preventDefault();
        else onClose();
      }}
      aria-labelledby="worker-dialog-title"
    >
      <header className="dialog-heading">
        <div>
          <span className="eyebrow">EQUIPO DEL NEGOCIO</span>
          <h2 id="worker-dialog-title">
            {worker ? "Editar trabajador" : "Nuevo trabajador"}
          </h2>
        </div>
        <button
          type="button"
          className="icon-button"
          aria-label="Cerrar formulario"
          onClick={onClose}
          disabled={busy}
        >
          <Icon name="close" />
        </button>
      </header>
      <form className="stack-form" onSubmit={submit} aria-busy={busy}>
        {message && (
          <div role="alert" className="alert alert-error">
            {message}
          </div>
        )}
        <Field
          name="name"
          label="Nombre completo"
          required
          value={values.name}
          onChange={update}
          error={errors.name}
          autoComplete="name"
          autoFocus
          maxLength={150}
        />
        <Field
          name="email"
          label="Correo electrónico"
          type="email"
          required
          value={values.email}
          onChange={update}
          error={errors.email}
          autoComplete="email"
          maxLength={254}
        />
        {worker ? (
          <label className="checkbox-label">
            <input
              name="is_active"
              type="checkbox"
              checked={values.is_active}
              onChange={update}
            />{" "}
            Cuenta activa
          </label>
        ) : (
          <>
            {[
              ["password", "Contraseña inicial"],
              ["password_confirmation", "Confirma la contraseña"],
            ].map(([name, label]) => (
              <Field
                key={name}
                name={name}
                label={label}
                type="password"
                required
                minLength={name === "password" ? 8 : undefined}
                value={values[name]}
                onChange={update}
                error={errors[name]}
                autoComplete="new-password"
              />
            ))}
            <p className="form-hint">
              La cuenta tendrá únicamente permisos de trabajador.
            </p>
          </>
        )}
        <footer className="dialog-actions">
          <button
            type="button"
            className="button button-quiet"
            onClick={onClose}
            disabled={busy}
          >
            Cancelar
          </button>
          <button className="button button-primary" disabled={busy}>
            {busy
              ? "Guardando…"
              : worker
                ? "Guardar cambios"
                : "Crear trabajador"}
          </button>
        </footer>
      </form>
    </dialog>
  );
}

export default function WorkersPage({ navigate }) {
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [modal, setModal] = useState(null);
  const [refresh, setRefresh] = useState(0);
  const [busyId, setBusyId] = useState(null);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    getWorkers(page, controller.signal)
      .then(setResult)
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [page, refresh]);

  async function toggle(worker) {
    setBusyId(worker.id);
    setError("");
    setMessage("");
    try {
      await api(`/workers/${worker.id}`, {
        method: "PATCH",
        data: {
          name: worker.name,
          email: worker.email,
          is_active: !worker.is_active,
        },
      });
      setMessage(
        worker.is_active
          ? "Cuenta desactivada. Su acceso al negocio quedó bloqueado."
          : "Cuenta activada.",
      );
      setRefresh((value) => value + 1);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusyId(null);
    }
  }

  return (
    <>
      <div className="page-heading page-heading-actions">
        <div>
          <span className="eyebrow">ADMINISTRACIÓN</span>
          <h1>Tu equipo</h1>
          <p>Gestiona los trabajadores y su acceso al negocio.</p>
        </div>
        <button
          className="button button-primary"
          onClick={() => setModal({ worker: null })}
        >
          <Icon name="plus" size={19} /> Nuevo trabajador
        </button>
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
      <section className="surface workers-surface">
        <div className="table-caption">
          <h2>Trabajadores</h2>
          <span>{result?.meta?.total ?? 0} cuentas</span>
        </div>
        {loading ? (
          <p role="status" className="empty-state">
            Cargando tu equipo…
          </p>
        ) : !result?.data?.length ? (
          <div className="empty-state">
            <div className="empty-icon">
              <Icon name="users" size={36} />
            </div>
            <h3>Tu equipo empieza aquí</h3>
            <p>Crea la primera cuenta de trabajador para tu negocio.</p>
            <button
              className="button button-quiet"
              onClick={() => setModal({ worker: null })}
            >
              Agregar trabajador <Icon name="arrow" size={18} />
            </button>
          </div>
        ) : (
          <>
            <div className="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th>Nombre</th>
                    <th>Correo electrónico</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {result.data.map((worker) => (
                    <tr key={worker.id}>
                      <td>
                        <strong>{worker.name}</strong>
                      </td>
                      <td>{worker.email}</td>
                      <td>
                        <span
                          className={`badge ${worker.is_active ? "badge-active" : "badge-inactive"}`}
                        >
                          {worker.is_active ? "Activo" : "Inactivo"}
                        </span>
                      </td>
                      <td>
                        <div className="table-actions">
                          <button onClick={() => setModal({ worker })}>
                            Editar
                          </button>
                          <button
                            disabled={busyId === worker.id}
                            onClick={() => toggle(worker)}
                          >
                            {busyId === worker.id
                              ? "Guardando…"
                              : worker.is_active
                                ? "Desactivar"
                                : "Activar"}
                          </button>
                          <button
                            onClick={() =>
                              navigate(
                                `/admin/restablecer?email=${encodeURIComponent(worker.email)}`,
                              )
                            }
                          >
                            Restablecer clave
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
                Página {result.meta.current_page} de {result.meta.last_page}
              </span>
              <div>
                <button
                  className="button button-quiet"
                  disabled={page <= 1}
                  onClick={() => setPage(page - 1)}
                >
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
        <WorkerDialog
          worker={modal.worker}
          onClose={() => setModal(null)}
          onSaved={(text) => {
            setModal(null);
            setMessage(text);
            setRefresh((value) => value + 1);
          }}
        />
      )}
    </>
  );
}
