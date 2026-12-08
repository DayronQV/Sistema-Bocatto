import { useState } from "react";
import AuthLayout from "../components/AuthLayout";
import Field from "../components/Field";
import Icon from "../components/Icon";
import { api } from "../services/api";
import { centralUrl, baseDomain, goToBusiness } from "../services/handoff";
import { loginDestination } from "../services/navigation";

// Identidad con la que se muestra el panel del superadministrador.
export const PLATFORM = { name: "BOCATTO", slug: null, logo_url: "/brands/bocatto/platform-logo.svg" };

export default function AuthPage({
  tenant,
  register,
  navigate,
  onAuthenticated,
  returnTo = "/catalogo",
  central = false,
}) {
  const [values, setValues] = useState({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
    business_slug: "",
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
            ...(values.business_slug ? { business_slug: values.business_slug } : {}),
          };
      const user = await api(register ? "/auth/register" : "/auth/login", {
        method: "POST",
        data,
      });
      // El personal trabaja en la dirección de su negocio: se le lleva allí con un código de un solo uso.
      // Si no se pudiera, se queda en el acceso central, que sigue funcionando.
      if (central && user.role !== "superadmin" && (await goToBusiness(user.role))) return;
      // El superadministrador no pertenece a ningún negocio: su panel es el de la plataforma.
      const business = !central
        ? tenant
        : user.role === "superadmin"
          ? PLATFORM
          : await api("/auth/business");
      onAuthenticated(user, business);
      navigate(loginDestination(user.role, returnTo), true);
    } catch (error) {
      setErrors(error.errors || {});
      setMessage(
        error.errors?.role
          ? ""
          : error.status === 422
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
          {central ? "ACCESO PARA NEGOCIOS" : "TU CUENTA, TU NEGOCIO FAVORITO"}
        </span>
        <h1>
          {central ? "Bienvenido a " : register ? "Crea tu cuenta en " : "Inicia sesión en "}
          <span>{central ? "BOCATTO" : tenant.name}</span>
        </h1>
        <p>
          {central
            ? "Accede a tu cuenta empresarial y gestiona tu negocio de comida rápida en la plataforma."
            : register
              ? "Regístrate como cliente y mantén tus datos en un solo lugar."
              : "Entra para finalizar tu compra y seguir tus pedidos."}
        </p>
      </header>
      <form onSubmit={submit} className="auth-form" aria-busy={busy}>
        {message && (
          <div role="alert" className="alert alert-error">
            {message}
          </div>
        )}
        {!central && !register && errors.role && (
          <div role="alert" className="alert alert-error auth-staff-notice">
            <strong>Esta cuenta es del personal de {tenant.name}.</strong>
            <span>Esta pantalla es solo para clientes. Inicia sesión desde el acceso de negocios de BOCATTO.</span>
            <a className="button button-primary" href={centralUrl(window.location, baseDomain())}>
              Ir al acceso de negocios
            </a>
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
          placeholder={central ? "tuempresa@bocatto.com" : "tucorreo@ejemplo.com"}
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
        {!register && errors.business_slug && (
          <Field label="Código del negocio" name="business_slug" icon="home"
            value={values.business_slug} onChange={update} error={errors.business_slug}
            placeholder="Ej. misterchef" required maxLength={63} autoComplete="off" />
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
          {!busy && !register && <Icon name="logout" />}
          {busy
            ? "Un momento…"
            : register
              ? "Crear mi cuenta"
              : "Entrar a mi cuenta"}{" "}
        </button>
      </form>
      {!central && <div className="auth-footer">
        <span>
          {register ? "¿Ya tienes una cuenta?" : `¿Nuevo en ${tenant.name}?`}
        </span>
        <a
          href={
            (register ? "/login" : "/registro") +
            (returnTo !== "/catalogo"
              ? "?continuar=" + encodeURIComponent(returnTo)
              : "")
          }
          onClick={(event) => {
            event.preventDefault();
            navigate(
              (register ? "/login" : "/registro") +
                (returnTo !== "/catalogo"
                  ? "?continuar=" + encodeURIComponent(returnTo)
                  : ""),
            );
          }}
        >
          {register ? "Iniciar sesión" : "Crear cuenta"}
        </a>
      </div>}
      {!central && (
        <div className="auth-footer auth-footer-back">
          <a
            href="/catalogo"
            onClick={(event) => {
              event.preventDefault();
              navigate("/catalogo");
            }}
          >
            ← Volver al catálogo
          </a>
        </div>
      )}
    </AuthLayout>
  );
}
