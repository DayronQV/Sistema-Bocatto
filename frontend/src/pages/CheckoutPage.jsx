import { useEffect, useRef, useState } from "react";
import ShopHeader from "../components/ShopHeader";
import Field from "../components/Field";
import Icon from "../components/Icon";
import ProductImage from "../components/ProductImage";
import LocationPicker from "../components/LocationPicker";
import { CartTotals } from "../components/CartContents";
import { api } from "../services/api";

export function ShoppingSteps({ complete = false }) {
  return (
    <ol className="shopping-steps" aria-label="Pasos del pedido">
      <li className="done">
        <span>
          <Icon name="check" size={19} />
        </span>
        Carrito
      </li>
      <li className={complete ? "done" : "current"}>
        <span>{complete ? <Icon name="check" size={19} /> : 2}</span>Datos y
        pago
      </li>
      <li className={complete ? "current" : ""}>
        <span>3</span>Confirmación
      </li>
    </ol>
  );
}
export default function CheckoutPage({ tenant, user, navigate, cart }) {
  const [values, setValues] = useState({
    billing_name: user.name,
    billing_email: user.email,
    document_number: "",
    delivery_phone: "",
    delivery_address: "",
    delivery_reference: "",
    delivery_lat: null,
    delivery_lng: null,
  });
  const [errors, setErrors] = useState({}),
    [error, setError] = useState(""),
    [notice, setNotice] = useState(""),
    [busy, setBusy] = useState(false);
  const checkoutKey = useRef(crypto.randomUUID());
  const pendingId = cart.data?.pending_order?.id;
  useEffect(() => {
    if (!pendingId) return;
    const controller = new AbortController();
    api(`/pedidos/${pendingId}`, { signal: controller.signal })
      .then((order) =>
        setValues((current) =>
          Object.fromEntries(
            Object.keys(current).map((key) => [
              key,
              order[key] ?? current[key],
            ]),
          ),
        ),
      )
      .catch((err) => {
        if (err.name !== "AbortError")
          setError(
            "No pudimos recuperar los datos del pedido anterior. Puedes completarlos nuevamente.",
          );
      });
    return () => controller.abort();
  }, [pendingId]);
  function update(event) {
    setValues((current) => ({
      ...current,
      [event.target.name]: event.target.value,
    }));
  }
  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    setError("");
    setNotice("");
    const data = {
      ...values,
      checkout_key: checkoutKey.current,
      cart_revision: cart.data.revision,
      cart_fingerprint: cart.data.fingerprint,
    };
    try {
      const order = await api("/pedidos", { method: "POST", data });
      await cart.refresh().catch(() => {});
      navigate(`/pedidos/${order.id}/pagar`);
    } catch (err) {
      setErrors(err.errors || {});
      if (err.status === 409) {
        await cart.refresh().catch(() => {});
        checkoutKey.current = crypto.randomUUID();
        setNotice(
          err.message +
            " Confirma nuevamente solo si estás de acuerdo con el resumen.",
        );
      } else
        setError(
          err.status === 422
            ? "Revisa los datos señalados y la disponibilidad de tu carrito."
            : "No pudimos registrar el pedido. Puedes reintentar con esta misma confirmación.",
        );
    } finally {
      setBusy(false);
    }
  }
  const data = cart.data;
  const existing =
    data?.pending_order && data.pending_order.cart_revision === data.revision;
  return (
    <div
      className="shopping-page"
      data-brand="generic"
    >
      <ShopHeader {...{ tenant, user, navigate, cart }} active="checkout" />
      <section className="shopping-container">
        <ShoppingSteps />
        <header className="checkout-mobile-heading">
          <h1>Completa tu pedido</h1>
          <p>Solo faltan tus datos y la dirección de entrega.</p>
        </header>
        {notice && (
          <div className="alert alert-info" role="alert">
            {notice}
          </div>
        )}
        {(error || cart.error) && (
          <div className="alert alert-error" role="alert">
            {error || cart.error}
          </div>
        )}
        {cart.loading ? (
          <div className="catalog-loading" role="status">
            Preparando tu pedido…
          </div>
        ) : !data?.items.length ? (
          <section className="shopping-surface empty-shopping">
            <Icon name="cart" size={40} />
            <h2>Agrega productos para continuar</h2>
            <button
              className="button button-primary"
              onClick={() => navigate("/catalogo")}
            >
              Explorar el menú
            </button>
          </section>
        ) : (
          <form className="checkout-columns" onSubmit={submit} aria-busy={busy}>
            <div className="checkout-forms">
              <section className="shopping-surface checkout-section">
                <h2>
                  <Icon name="user" size={29} />
                  Datos del cliente
                </h2>
                <div className="checkout-field-grid">
                  <Field
                    name="billing_name"
                    label="Nombres y apellidos"
                    icon="user"
                    autoComplete="name"
                    required
                    minLength={3}
                    maxLength={180}
                    value={values.billing_name}
                    onChange={update}
                    error={errors.billing_name}
                  />
                  <Field
                    name="billing_email"
                    label="Correo electrónico"
                    icon="mail"
                    type="email"
                    autoComplete="email"
                    required
                    maxLength={254}
                    value={values.billing_email}
                    onChange={update}
                    error={errors.billing_email}
                  />
                  <Field
                    name="document_number"
                    label="Cédula"
                    icon="receipt"
                    inputMode="numeric"
                    pattern="[0-9]{10}"
                    title="Ingresa los 10 dígitos de la cédula."
                    placeholder="0102030405"
                    required
                    minLength={10}
                    maxLength={10}
                    value={values.document_number}
                    onChange={update}
                    error={errors.document_number}
                  />
                  <Field
                    name="delivery_phone"
                    label="Celular"
                    icon="phone"
                    type="tel"
                    inputMode="tel"
                    pattern="09[0-9]{8}"
                    title="Ingresa un celular de 10 dígitos que comience con 09."
                    placeholder="0991234567"
                    autoComplete="tel-national"
                    required
                    maxLength={10}
                    value={values.delivery_phone}
                    onChange={update}
                    error={errors.delivery_phone}
                  />
                </div>
              </section>
              <section className="shopping-surface checkout-section">
                <h2>
                  <Icon name="pin" size={29} />
                  Dirección de entrega
                </h2>
                <div className="checkout-field-grid single-column">
                  <Field
                    name="delivery_address"
                    label="Dirección"
                    icon="home"
                    required
                    minLength={5}
                    maxLength={255}
                    autoComplete="street-address"
                    placeholder="Calle principal, intersección y número de casa"
                    value={values.delivery_address}
                    onChange={update}
                    error={errors.delivery_address}
                  />
                  <Field
                    name="delivery_reference"
                    label="Referencia del domicilio"
                    icon="receipt"
                    required
                    minLength={3}
                    maxLength={255}
                    placeholder="Ej. Casa de dos pisos frente al parque"
                    value={values.delivery_reference}
                    onChange={update}
                    error={errors.delivery_reference}
                  />
                </div>
                <div className="checkout-location">
                  <h3>
                    <Icon name="pin" size={22} />
                    Ubicación en el mapa
                  </h3>
                  <p className="checkout-location-lead">
                    Ayuda al repartidor a encontrarte: marca tu domicilio en el
                    mapa. Es opcional y puedes ajustarlo arrastrando el
                    marcador.
                  </p>
                  <LocationPicker
                    value={{
                      lat: values.delivery_lat,
                      lng: values.delivery_lng,
                    }}
                    onChange={(lat, lng) =>
                      setValues((current) => ({
                        ...current,
                        delivery_lat: lat,
                        delivery_lng: lng,
                      }))
                    }
                  />
                  {(errors.delivery_lat || errors.delivery_lng) && (
                    <p role="alert" className="field-error">
                      {(errors.delivery_lat || errors.delivery_lng)[0]}
                    </p>
                  )}
                </div>
              </section>
              <button
                type="button"
                className="continue-shopping"
                onClick={() => navigate("/carrito")}
              >
                Volver a mi carrito
              </button>
            </div>
            <aside className="shopping-surface checkout-summary">
              <h2>
                <Icon name="receipt" size={29} />
                Detalle del pedido
              </h2>
              <div className="checkout-product-list">
                {data.items.map((item) => (
                  <article key={item.product_id}>
                    <ProductImage product={item} />
                    <div>
                      <strong>{item.name}</strong>
                      <small>{item.category}</small>
                      <span>Cant: {item.quantity}</span>
                    </div>
                    <b>
                      {item.subtotal &&
                        new Intl.NumberFormat("en-US", {
                          style: "currency",
                          currency: "USD",
                        }).format(Number(item.subtotal))}
                    </b>
                  </article>
                ))}
              </div>
              <CartTotals data={data} />
              {data.issues.length > 0 && (
                <div className="cart-issues" role="alert">
                  {data.issues.map((issue) => (
                    <p key={issue}>{issue}</p>
                  ))}
                  <button type="button" onClick={() => navigate("/carrito")}>
                    Revisar carrito
                  </button>
                </div>
              )}
              {errors.cart && (
                <p role="alert" className="field-error">
                  {errors.cart[0]}
                </p>
              )}
              {existing ? (
                <>
                  <p className="pending-cart-notice">
                    Esta selección ya tiene un pedido pendiente.
                  </p>
                  <button
                    type="button"
                    className="button button-primary cart-checkout"
                    onClick={() =>
                      navigate(`/pedidos/${data.pending_order.id}/pagar`)
                    }
                  >
                    Continuar al pago
                  </button>
                </>
              ) : (
                <button
                  type="submit"
                  className="button button-primary cart-checkout"
                  disabled={
                    busy || cart.busy || !!data.issues.length
                  }
                >
                  <Icon name="receipt" size={23} />
                  {busy ? "Preparando…" : "Continuar al pago"}
                  <Icon name="arrow" size={20} />
                </button>
              )}
              <p className="checkout-security">
                <Icon name="shield" size={20} />
                Tu información pertenece solo a este negocio.
              </p>
            </aside>
          </form>
        )}
      </section>
    </div>
  );
}
