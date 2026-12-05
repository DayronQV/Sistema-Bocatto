import { useState } from "react";
import AuthLayout from "../components/AuthLayout";
import Field from "../components/Field";
import Icon from "../components/Icon";
import { api } from "../services/api";

export default function AuthPage({
  tenant,
  register,
  navigate,
  onAuthenticated,
  returnTo = "/cuenta",
}) {
  const [values, setValues] = useState({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
    remember: false,
  });
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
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
      const data = register
        ? {
            name: values.name,
            email: values.email,
            password: values.password,
            password_confirmation: values.password_confirmation,
          }
        : {
            email: values.email,
            password: values.password,
            remember: values.remember,
          };
      const user = await api(register ? "/auth/register" : "/auth/login", {
        method: "POST",
        data,
      });
      onAuthenticated(user);
      navigate(user.role === "customer" ? returnTo : "/cuenta", true);
    } catch (error) {
      setErrors(error.errors || {});
      setMessage(
        error.status === 422
          ? "Revisa los datos señalados e intenta nuevamente."
          : error.message || "No pudimos conectarnos. Intenta nuevamente.",
      );
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthLayout tenant={tenant}>
      <header className="auth-heading">
        <span className="eyebrow">
          {register
            ? "TU CUENTA, TU NEGOCIO FAVORITO"
            : "QUÉ BUENO TENERTE AQUÍ"}
        </span>
        <h1>
          {register ? "Crea tu cuenta en " : "Bienvenido a "}
          <span>{tenant.name}</span>{" "}
          {!register && (
            <span className="wave" aria-hidden="true">
              👋
            </span>
          )}
        </h1>
        <p>
          {register
            ? "Regístrate como cliente y mantén tus datos en un solo lugar."
            : "Accede a tu cuenta para gestionar tus pedidos o tu tienda."}
        </p>
      </header>
      <form onSubmit={submit} className="auth-form" aria-busy={busy}>
        {message && (
          <div role="alert" className="alert alert-error">
            {message}
          </div>
        )}
        {register && (
          <Field
            label="Nombre completo"
            name="name"
            icon="user"
            value={values.name}
            onChange={update}
            error={errors.name}
            placeholder="¿Cómo te llamas?"
            required
            maxLength={150}
            autoComplete="name"
          />
        )}
        <Field
          label="Correo electrónico"
          name="email"
          icon="mail"
          type="email"
          value={values.email}
          onChange={update}
          error={errors.email}
          placeholder="tucorreo@ejemplo.com"
          required
          maxLength={254}
          autoComplete="username"
        />
        <Field
          label="Contraseña"
          name="password"
          icon="lock"
          type="password"
          value={values.password}
          onChange={update}
          error={errors.password}
          placeholder={
            register ? "Crea una contraseña segura" : "Ingresa tu contraseña"
          }
          required
          minLength={register ? 8 : undefined}
          autoComplete={register ? "new-password" : "current-password"}
        />
        {register && (
          <Field
            label="Confirma tu contraseña"
            name="password_confirmation"
            icon="lock"
            type="password"
            value={values.password_confirmation}
            onChange={update}
            error={errors.password_confirmation}
            placeholder="Escríbela una vez más"
            required
            autoComplete="new-password"
          />
        )}
        {!register && (
          <label className="checkbox-label">
            <input
              name="remember"
              type="checkbox"
              checked={values.remember}
              onChange={update}
            />{" "}
            Mantener sesión iniciada
          </label>
        )}
        {register && (
          <p className="form-hint">
            Tu cuenta de cliente será exclusiva de {tenant.name}.
          </p>
        )}
        <button
          type="submit"
          className="button button-primary auth-submit"
          disabled={busy}
        >
          {busy
            ? "Un momento…"
            : register
              ? "Crear mi cuenta"
              : "Entrar a mi cuenta"}{" "}
          {!busy && <Icon name="arrow" />}
        </button>
      </form>
      <div className="auth-footer">
        <span>
          {register ? "¿Ya tienes una cuenta?" : `¿Nuevo en ${tenant.name}?`}
        </span>
        <a
          href={
            (register ? "/login" : "/registro") +
            (returnTo !== "/cuenta"
              ? "?continuar=" + encodeURIComponent(returnTo)
              : "")
          }
          onClick={(event) => {
            event.preventDefault();
            navigate(
              (register ? "/login" : "/registro") +
                (returnTo !== "/cuenta"
                  ? "?continuar=" + encodeURIComponent(returnTo)
                  : ""),
            );
          }}
        >
          {register ? "Iniciar sesión" : "Crear cuenta"}
        </a>
      </div>
      <p className="access-help">
        Si necesitas restablecer tu contraseña, contacta al administrador del
        negocio.
      </p>
    </AuthLayout>
  );
}
