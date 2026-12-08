import ShopHeader from "../components/ShopHeader";
import CartContents, { CartTotals } from "../components/CartContents";
import Icon from "../components/Icon";

export default function CartPage({ tenant, user, navigate, cart }) {
  const Content = user?.role === "customer" ? "section" : "main";
  const data = cart.data;
  return (
    <div
      className="shopping-page"
      data-brand="generic"
    >
      <ShopHeader {...{ tenant, user, navigate, cart }} active="cart" />
      <Content className="shopping-container">
        <header className="shopping-page-heading">
          <span className="eyebrow">UN POCO MÁS CERCA DE TU ANTOJO</span>
          <h1>
            <Icon name="cart" size={33} />
            Mi carrito
          </h1>
          <p>
            Revisa tus productos y elige las cantidades que quieras disfrutar.
          </p>
        </header>
        {!cart.allowed ? (
          <div className="alert alert-info">
            Para comprar necesitas una cuenta de cliente de este negocio.
          </div>
        ) : (
          <>
            {cart.error && (
              <div className="alert alert-error" role="alert">
                {cart.error}
                <button onClick={() => cart.refresh().catch(() => {})}>
                  Actualizar
                </button>
              </div>
            )}
            <div className="cart-page-columns">
              <section className="shopping-surface">
                <h2>
                  Tu selección{" "}
                  <span className="count-pill">
                    {data?.item_count || 0} productos
                  </span>
                </h2>
                <CartContents cart={cart} />
              </section>
              <aside className="shopping-surface cart-summary-card">
                <h2>Resumen de tu pedido</h2>
                {data && <CartTotals data={data} />}
                <p className="delivery-note">
                  <Icon name="truck" size={20} />
                  Entrega a domicilio sin costo de envío.
                </p>
                {data?.pending_order &&
                data.pending_order.cart_revision === data.revision ? (
                  <>
                    <p className="pending-cart-notice">
                      Esta selección ya tiene un pedido pendiente de pago.
                    </p>
                    <button
                      className="button button-primary cart-checkout"
                      onClick={() =>
                        navigate(`/pedidos/${data.pending_order.id}`)
                      }
                    >
                      Ver pedido pendiente <Icon name="arrow" />
                    </button>
                    <button
                      className="button button-outline"
                      disabled={cart.busy}
                      onClick={() => cart.reopen().catch(() => {})}
                    >
                      Modificar mi pedido
                    </button>
                  </>
                ) : (
                  <button
                    className="button button-primary cart-checkout"
                    disabled={
                      cart.busy ||
                      cart.loading ||
                      !data?.items.length ||
                      !!data.issues.length
                    }
                    onClick={() => navigate("/checkout")}
                  >
                    {cart.guest ? "Inicia sesión para comprar" : "Continuar con mi pedido"}{" "}
                    <Icon name="arrow" />
                  </button>
                )}
                <button
                  className="cart-keep-shopping"
                  onClick={() => navigate("/catalogo")}
                >
                  <Icon name="arrow" size={18} /> Seguir comprando
                </button>
                {!!data?.issues.length && (
                  <div className="cart-issues" role="alert">
                    {data.issues.map((issue) => (
                      <p key={issue}>{issue}</p>
                    ))}
                    <p>Retira los productos no disponibles para continuar.</p>
                  </div>
                )}
                {cart.guest && (
                  <p className="form-hint">
                    Para finalizar tu compra necesitas iniciar sesión o{" "}
                    <a
                      href="/registro"
                      onClick={(event) => {
                        event.preventDefault();
                        navigate("/registro?continuar=" + encodeURIComponent("/carrito"));
                      }}
                    >
                      crear una cuenta
                    </a>
                    . Conservaremos tu carrito.
                  </p>
                )}
              </aside>
            </div>
          </>
        )}
      </Content>
    </div>
  );
}
