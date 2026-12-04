import Icon from "./Icon";

export default function AuthLayout({ tenant, children }) {
  const bocatto = tenant.slug === "bocatto";

  return (
    <main className="auth-page" data-brand={bocatto ? "bocatto" : "generic"}>
      <div className="auth-orb auth-orb-top" />
      <div className="auth-orb auth-orb-bottom" />
      <section className="auth-card">
        <aside
          className={`auth-art ${bocatto ? "bocatto-art" : "generic-art"}`}
          aria-label={tenant.name}
        >
          {bocatto ? (
            <img
              src="/brands/bocatto/auth-art.png"
              alt="BOCATTO. Tu comida rápida, a un solo clic. Hamburguesa, papas y bebida."
            />
          ) : (
            <div className="generic-art-content">
              <Icon name="shield" size={64} />
              <h2>{tenant.name}</h2>
              <p>
                Tu negocio.
                <br />
                Tu cuenta.
                <br />
                Todo en un solo lugar.
              </p>
            </div>
          )}
        </aside>
        <div className="auth-form-panel">
          <div className="auth-mobile-brand">{tenant.name}</div>
          {children}
        </div>
      </section>
      <p className="auth-bottom-note">
        <Icon name="shield" size={15} /> Un acceso seguro, exclusivo para{" "}
        {tenant.name}.
      </p>
    </main>
  );
}
