import Icon from "./Icon";

// BOCATTO identifica a la plataforma; las cuentas pertenecen a cada negocio.
export default function AuthLayout({ children }) {
  return (
    <main className="saas-auth">
      <div className="saas-orb saas-orb-top" aria-hidden="true" />
      <div className="saas-orb saas-orb-bottom" aria-hidden="true" />
      <section className="saas-card" aria-label="Acceso a BOCATTO">
        <aside className="saas-art" aria-label="BOCATTO, plataforma para negocios">
          <div className="saas-logo">
            <img src="/brands/bocatto/platform-logo.svg" alt="" width="126" height="100" />
            <strong>BOCATTO</strong>
            <span aria-hidden="true" />
          </div>
          <div className="saas-badge">
            <Icon name="home" size={31} />
            <span>Plataforma SaaS para<br />negocios de comida rápida</span>
          </div>
          <h2>Gestiona tu negocio<br />de comida rápida<br />en un solo lugar.</h2>
          <ul className="saas-features">
            <li><Icon name="burger" />Administra tu catálogo</li>
            <li><Icon name="cart" />Recibe y gestiona pedidos</li>
            <li><Icon name="users" />Controla tu equipo de trabajo</li>
          </ul>
          <div className="saas-gold-wave" aria-hidden="true" />
          <img className="saas-food" src="/brands/bocatto/menu-burger.webp" alt="" width="512" height="512" decoding="async" />
        </aside>
        <div className="saas-form-panel">
          <div className="saas-mobile-brand"><img src="/brands/bocatto/platform-logo.svg" alt="" width="48" height="40" />BOCATTO</div>
          {children}
        </div>
      </section>
      <p className="saas-bottom-note"><Icon name="burger" size={23} /><span><strong>BOCATTO</strong> – Plataforma SaaS para negocios de comida rápida</span></p>
    </main>
  );
}
