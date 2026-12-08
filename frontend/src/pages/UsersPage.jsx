import { useEffect, useRef, useState } from "react";
import Field from "../components/Field";
import Icon from "../components/Icon";
import { api, getUsers } from "../services/api";

function UserDialog({ staffUser, onClose, onSaved }) {
  const dialog = useRef(null);
  const [values, setValues] = useState({
    name: staffUser?.name || "",
    email: staffUser?.email || "",
    role: staffUser?.role || "dispatcher",
    is_active: staffUser?.is_active ?? true,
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
      const data = staffUser
        ? {
            name: values.name,
            email: values.email,
            is_active: values.is_active,
            role: values.role,
          }
        : {
            name: values.name,
            email: values.email,
            password: values.password,
            password_confirmation: values.password_confirmation,
            role: values.role,
          };
      await api(staffUser ? `/users/${staffUser.id}` : "/users", {
        method: staffUser ? "PATCH" : "POST",
        data,
      });
      onSaved(
        staffUser
          ? "Los datos del usuario se actualizaron."
          : "Usuario creado. Entrega sus credenciales por un canal seguro.",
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
      className="user-dialog"
      onCancel={(event) => {
        if (busy) event.preventDefault();
        else onClose();
      }}
      aria-labelledby="user-dialog-title"
    >
      <header className="dialog-heading">
        <div>
          <span className="eyebrow">EQUIPO DEL NEGOCIO</span>
          <h2 id="user-dialog-title">
            {staffUser ? "Editar usuario" : "Nuevo usuario"}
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
        <div className="field">
          <label htmlFor="staff-role">Rol</label>
          <div className={`field-control ${errors.role ? "field-invalid" : ""}`}>
            <select
              id="staff-role"
              name="role"
              required
              value={values.role}
              onChange={update}
              aria-invalid={Boolean(errors.role)}
              aria-describedby={errors.role ? "staff-role-error" : "staff-role-help"}
            >
              <option value="dispatcher">Despachador</option>
              <option value="delivery">Repartidor</option>
              <option value="admin">Administrador</option>
            </select>
          </div>
          {errors.role && (
            <p className="field-error" id="staff-role-error">
              {Array.isArray(errors.role) ? errors.role[0] : errors.role}
            </p>
          )}
          <p className="form-hint" id="staff-role-help">
            {values.role === "admin"
              ? "Administra el catálogo, el personal y los pedidos de este negocio."
              : values.role === "delivery"
                ? "Ve los pedidos que se le asignan y los marca como entregados."
                : "Consulta pedidos pagados y los envía asignando un repartidor."}
          </p>
        </div>
        {staffUser ? (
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
              : staffUser
                ? "Guardar cambios"
                : "Crear usuario"}
          </button>
        </footer>
      </form>
    </dialog>
  );
}

export default function UsersPage({ currentUser }) {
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
    getUsers(page, controller.signal)
      .then(setResult)
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [page, refresh]);

  async function toggle(staffUser) {
    setBusyId(staffUser.id);
    setError("");
    setMessage("");
    try {
      await api(`/users/${staffUser.id}`, {
        method: "PATCH",
        data: {
          name: staffUser.name,
          email: staffUser.email,
          is_active: !staffUser.is_active,
          role: staffUser.role,
        },
      });
      setMessage(
        staffUser.is_active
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
          <h1>Usuarios</h1>
          <p>Administra las cuentas de administradores, despachadores y repartidores de tu negocio.</p>
        </div>
        <button
          className="button button-primary"
          onClick={() => setModal({ staffUser: null })}
        >
          <Icon name="plus" size={19} /> Nuevo usuario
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
      <section className="surface users-surface">
        <div className="table-caption">
          <h2>Usuarios</h2>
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
            <p>Crea la primera cuenta de usuario para tu negocio.</p>
            <button
              className="button button-quiet"
              onClick={() => setModal({ staffUser: null })}
            >
              Agregar usuario <Icon name="arrow" size={18} />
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
                    <th>Rol</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {result.data.map((staffUser) => (
                    <tr key={staffUser.id}>
                      <td>
                        <strong>{staffUser.name}</strong>
                      </td>
                      <td>{staffUser.email}</td>
                      <td>
                        {{
                          admin: "Administrador",
                          dispatcher: "Despachador",
                          delivery: "Repartidor",
                        }[staffUser.role] || staffUser.role}
                      </td>
                      <td>
                        <span
                          className={`badge ${staffUser.is_active ? "badge-active" : "badge-inactive"}`}
                        >
                          {staffUser.is_active ? "Activo" : "Inactivo"}
                        </span>
                      </td>
                      <td>
                        {staffUser.id === currentUser.id ? (
                          <span className="form-hint">
                            Tu cuenta · Edita tus datos desde Mi cuenta
                          </span>
                        ) : (
                          <div className="table-actions">
                            <button onClick={() => setModal({ staffUser })}>
                              Editar
                            </button>
                            <button
                              disabled={busyId === staffUser.id}
                              onClick={() => toggle(staffUser)}
                            >
                              {busyId === staffUser.id
                                ? "Guardando…"
                                : staffUser.is_active
                                  ? "Desactivar"
                                  : "Activar"}
                            </button>
                          </div>
                        )}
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
        <UserDialog
          staffUser={modal.staffUser}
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
