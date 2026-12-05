import { useState } from "react";
import Field from "../components/Field";
import Icon from "../components/Icon";
import { api } from "../services/api";

export default function AccountPage({ user, tenant, onUpdated }) {
  const [profile, setProfile] = useState({
    name: user.name,
    email: user.email,
    current_password: "",
  });
  const [profileErrors, setProfileErrors] = useState({});
  const [profileMessage, setProfileMessage] = useState("");
  const [profileSuccess, setProfileSuccess] = useState(false);
  const [profileBusy, setProfileBusy] = useState(false);
  const emailChanged = profile.email.trim().toLowerCase() !== user.email;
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
    dispatcher: "Despachador",
    customer: "Cliente",
  };

  async function saveProfile(event) {
    event.preventDefault();
    setProfileBusy(true);
    setProfileErrors({});
    setProfileMessage("");
    setProfileSuccess(false);
    try {
      const updated = await api("/auth/profile", {
        method: "PATCH",
        data: {
          name: profile.name,
          email: profile.email,
          ...(emailChanged ? { current_password: profile.current_password } : {}),
        },
      });
      onUpdated(updated);
      setProfile({
        name: updated.name,
        email: updated.email,
        current_password: "",
      });
      setProfileMessage(
        emailChanged
          ? "Datos guardados. Usa tu nuevo correo para iniciar sesión. Las demás sesiones se cerraron."
          : "Tus datos se guardaron correctamente.",
      );
      setProfileSuccess(true);
    } catch (error) {
      setProfileErrors(error.errors || {});
      setProfileMessage(error.message);
    } finally {
      setProfileBusy(false);
    }
  }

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
          <form
            className="stack-form account-profile-form"
            onSubmit={saveProfile}
            aria-busy={profileBusy}
          >
            <div>
              <h3>Datos personales</h3>
              <p>Actualiza tu nombre y tu correo electrónico.</p>
            </div>
            {profileMessage && (
              <div
                className={`alert ${profileSuccess ? "alert-success" : "alert-error"}`}
                role={profileSuccess ? "status" : "alert"}
              >
                {profileMessage}
              </div>
            )}
            <Field
              name="name"
              label="Nombre completo"
              required
              maxLength={150}
              autoComplete="name"
              value={profile.name}
              error={profileErrors.name}
              onChange={(event) => setProfile({ ...profile, name: event.target.value })}
            />
            <Field
              name="email"
              label="Correo electrónico"
              type="email"
              required
              maxLength={254}
              autoComplete="email"
              value={profile.email}
              error={profileErrors.email}
              onChange={(event) => setProfile({ ...profile, email: event.target.value })}
            />
            {emailChanged && (
              <>
                <p>Confirma tu contraseña actual para cambiar el correo de acceso.</p>
                <Field
                  name="profile_current_password"
                  label="Contraseña actual para cambiar el correo"
                  type="password"
                  required
                  autoComplete="current-password"
                  value={profile.current_password}
                  error={profileErrors.current_password}
                  onChange={(event) => setProfile({ ...profile, current_password: event.target.value })}
                />
              </>
            )}
            <button className="button button-primary" disabled={profileBusy || busy}>
              {profileBusy ? "Guardando…" : "Guardar datos"}
            </button>
          </form>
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
            <button className="button button-primary" disabled={busy || profileBusy}>
              {busy ? "Guardando…" : "Actualizar contraseña"}
            </button>
          </form>
        </section>
      </div>
    </>
  );
}
