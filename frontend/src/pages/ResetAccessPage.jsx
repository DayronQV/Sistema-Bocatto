import { useState } from "react";
import Field from "../components/Field";
import Icon from "../components/Icon";
import { api } from "../services/api";

export default function ResetAccessPage() {
  const [values, setValues] = useState({
    email: new URLSearchParams(window.location.search).get("email") || "",
    password: "",
    password_confirmation: "",
    current_password: "",
  });
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [success, setSuccess] = useState(false);
  const [busy, setBusy] = useState(false);

  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setMessage("");
    setErrors({});
    setSuccess(false);
    try {
      await api("/admin/password-resets", { method: "POST", data: values });
      setValues({
        email: "",
        password: "",
        password_confirmation: "",
        current_password: "",
      });
      setMessage(
        "Contraseña restablecida. Entrega la nueva clave al titular por un canal seguro.",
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
        <span className="eyebrow">ADMINISTRACIÓN</span>
        <h1>Restablecer acceso</h1>
        <p>
          Ayuda a un cliente o trabajador de tu negocio a recuperar su acceso.
        </p>
      </div>
      <section className="surface narrow-surface">
        <div className="security-note">
          <Icon name="shield" />
          <p>
            Verifica la identidad del titular antes de continuar. Confirma la
            operación con tu propia contraseña de administrador.
          </p>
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
          <Field
            name="email"
            label="Correo de la cuenta"
            type="email"
            required
            value={values.email}
            onChange={(event) =>
              setValues({ ...values, email: event.target.value })
            }
            error={errors.email}
            autoComplete="off"
          />
          {[
            ["password", "Nueva contraseña de la cuenta"],
            ["password_confirmation", "Confirma la nueva contraseña"],
            ["current_password", "Tu contraseña de administrador"],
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
            {busy ? "Restableciendo…" : "Restablecer contraseña"}
          </button>
        </form>
      </section>
    </>
  );
}
