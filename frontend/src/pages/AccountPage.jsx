import { useState } from "react";
import Field from "../components/Field";
import Icon from "../components/Icon";
import { api } from "../services/api";

export default function AccountPage({ user, tenant }) {
  const [values, setValues] = useState({
    current_password: "",
    password: "",
    password_confirmation: "",
  });
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [success, setSuccess] = useState(false);
  const [busy, setBusy] = useState(false);
  const roles = {
    admin: "Administrador",
    worker: "Trabajador",
    customer: "Cliente",
  };

  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setMessage("");
    setErrors({});
    setSuccess(false);
    try {
      await api("/auth/password", { method: "PUT", data: values });
      setValues({
        current_password: "",
        password: "",
        password_confirmation: "",
      });
      setMessage(
        "Tu contraseña se actualizó. Las demás sesiones deberán iniciar de nuevo.",
      );
      setSuccess(true);
    } catch (error) {
      setErrors(error.errors || {});
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <div className="page-heading">
        <span className="eyebrow">{tenant.name}</span>
        <h1>Mi cuenta</h1>
        <p>Tu información y la seguridad de tu acceso.</p>
      </div>
      <div className="account-grid">
        <section className="surface profile-card">
          <div className="profile-avatar">
            {user.name.slice(0, 1).toUpperCase()}
          </div>
          <h2>{user.name}</h2>
          <span className="badge badge-active">{roles[user.role]}</span>
          <dl className="profile-details">
            <dt>Correo electrónico</dt>
            <dd>{user.email}</dd>
            <dt>Negocio</dt>
            <dd>{tenant.name}</dd>
            <dt>Estado de la cuenta</dt>
            <dd>Activa</dd>
          </dl>
        </section>
        <section className="surface">
          <div className="section-title">
            <Icon name="shield" />
            <div>
              <h2>Cambiar contraseña</h2>
              <p>Elige una clave que solo tú conozcas.</p>
            </div>
          </div>
          <form className="stack-form" onSubmit={submit} aria-busy={busy}>
            {message && (
              <div
                className={`alert ${success ? "alert-success" : "alert-error"}`}
                role={success ? "status" : "alert"}
              >
                {message}
              </div>
            )}
            {[
              ["current_password", "Contraseña actual"],
              ["password", "Nueva contraseña"],
              ["password_confirmation", "Confirma la nueva contraseña"],
            ].map(([name, label]) => (
              <Field
                key={name}
                name={name}
                label={label}
                type="password"
                required
                value={values[name]}
                onChange={(event) =>
                  setValues({ ...values, [name]: event.target.value })
                }
                error={errors[name]}
                autoComplete={
                  name === "current_password"
                    ? "current-password"
                    : "new-password"
                }
                minLength={name === "password" ? 8 : undefined}
              />
            ))}
            <button className="button button-primary" disabled={busy}>
              {busy ? "Guardando…" : "Actualizar contraseña"}
            </button>
          </form>
        </section>
      </div>
    </>
  );
}
