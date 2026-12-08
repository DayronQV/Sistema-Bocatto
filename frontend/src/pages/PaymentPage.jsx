import { useEffect, useRef, useState } from "react";
import ShopHeader from "../components/ShopHeader";
import Icon from "../components/Icon";
import Field from "../components/Field";
import { CartTotals } from "../components/CartContents";
import { money } from "../components/catalog";
import { ShoppingSteps } from "./CheckoutPage";
import { api } from "../services/api";

const messages = {
  insufficient_balance:
    "La tarjeta no tiene saldo suficiente. Intenta con otra tarjeta.",
  expired_card: "La tarjeta está vencida.",
  inactive_card: "La tarjeta está deshabilitada.",
  invalid_details: "El titular, el vencimiento o el CVV no coinciden.",
  unknown_card:
    "No pudimos procesar esta tarjeta. Verifica los datos e intenta nuevamente.",
};

// El formulario conserva datos solo en memoria mientras se confirma el resultado.
export default function PaymentPage({ tenant, user, navigate, cart, orderId }) {
  const [order, setOrder] = useState(null),
    [cards, setCards] = useState([]);
  const [loading, setLoading] = useState(true),
    [busy, setBusy] = useState(false);
  const [error, setError] = useState(""),
    [errors, setErrors] = useState({});
  const [values, setValues] = useState({
    card_number: "",
    holder_name: "",
    expiry: "",
    cvv: "",
  });
  const key = useRef(crypto.randomUUID()),
    sending = useRef(false);
  useEffect(() => {
    const controller = new AbortController();
    Promise.all([
      api("/orders/" + orderId, { signal: controller.signal }),
      api("/payment-cards", { signal: controller.signal }),
    ])
      .then(([result, fixtures]) => {
        setOrder(result);
        setCards(fixtures);
      })
      .catch((err) => {
        if (err.name !== "AbortError")
          setError(
            err.status === 404
              ? "No encontramos ese pedido en tu cuenta."
              : "No pudimos preparar el pago. Recarga la página para reintentar.",
          );
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [orderId]);
  function update(event) {
    key.current = crypto.randomUUID();
    setValues((current) => ({
      ...current,
      [event.target.name]: event.target.value,
    }));
  }
  async function edit() {
    try {
      await cart.reopen();
      navigate("/carrito");
    } catch (err) {
      setError(err.message);
    }
  }
  async function submit(event) {
    event.preventDefault();
    if (sending.current) return;
    sending.current = true;
    setBusy(true);
    setError("");
    setErrors({});
    try {
      const result = await api("/orders/" + orderId + "/payments", {
        method: "POST",
        data: { ...values, request_key: key.current },
      });
      setValues((current) => ({ ...current, cvv: "" }));
      setOrder(result.order);
      key.current = crypto.randomUUID();
      if (result.attempt.outcome === "approved") {
        await cart.refresh().catch(() => {});
        navigate("/pedidos/" + orderId);
      } else
        setError(
          messages[result.attempt.result_code] ||
            "No pudimos procesar el pago. Intenta nuevamente.",
        );
    } catch (err) {
      setErrors(err.errors || {});
      setError(
        err.status === 422
          ? "Revisa los campos señalados."
          : err.status
            ? err.message
            : "No pudimos confirmar el resultado. Reintenta sin cambiar los datos; no se duplicará el cobro.",
      );
      if (err.status === 409) {
        const fresh = await api("/orders/" + orderId).catch(() => null);
        if (fresh) setOrder(fresh);
      }
    } finally {
      sending.current = false;
      setBusy(false);
    }
  }
  const payable =
    order &&
    ["pending", "failed"].includes(order.payment_status) &&
    !order.superseded_at &&
    !order.payment_expired &&
    order.remaining_attempts > 0;
  return (
    <div
      className="shopping-page"
      data-brand="generic"
    >
      <ShopHeader {...{ tenant, user, navigate, cart }} active="checkout" />
      <section className="shopping-container">
        <ShoppingSteps />
        {loading ? (
          <div className="catalog-loading" role="status">
            Preparando el pago…
          </div>
        ) : !order ? (
          <div className="alert alert-error" role="alert">
            {error}
          </div>
        ) : (
          <>
            <header className="payment-heading">
              <span className="eyebrow">ÚLTIMO PASO · PEDIDO #{order.id}</span>
              <h1>Completa tu compra</h1>
              <p>Revisa tus datos y completa tu pago.</p>
            </header>
            {error && (
              <div className="alert alert-error" role="alert">
                {error}
              </div>
            )}
            <div className="checkout-columns">
              <div className="checkout-forms">
                <section className="shopping-surface checkout-section">
                  <h2>
                    <Icon name="user" size={29} /> Datos del cliente
                  </h2>
                  <dl className="payment-contact-grid">
                    <div>
                      <dt>Nombres y apellidos</dt>
                      <dd>{order.billing_name}</dd>
                    </div>
                    <div>
                      <dt>Correo electrónico</dt>
                      <dd>{order.billing_email}</dd>
                    </div>
                    <div>
                      <dt>Cédula</dt>
                      <dd>{order.document_number}</dd>
                    </div>
                    <div>
                      <dt>Celular</dt>
                      <dd>{order.delivery_phone}</dd>
                    </div>
                  </dl>
                </section>
                <section className="shopping-surface checkout-section">
                  <h2>
                    <Icon name="pin" size={29} /> Dirección de entrega
                  </h2>
                  <dl className="payment-contact-grid">
                    <div>
                      <dt>Dirección</dt>
                      <dd>{order.delivery_address}</dd>
                    </div>
                    <div>
                      <dt>Referencia</dt>
                      <dd>{order.delivery_reference}</dd>
                    </div>
                  </dl>
                </section>
                <section className="shopping-surface checkout-section">
                  <h2>
                    <Icon name="card" size={29} /> Método de pago
                  </h2>
                  {order.payment_status === "paid" ? (
                    <div className="payment-blocked">
                      <h3>Este pedido ya está pagado</h3>
                      <button
                        className="button button-primary"
                        onClick={() => navigate("/pedidos/" + orderId)}
                      >
                        Ver confirmación
                      </button>
                    </div>
                  ) : !payable ? (
                    <div className="payment-blocked">
                      <h3>
                        {order.superseded_at
                          ? "Este pedido fue reemplazado"
                          : order.payment_expired
                            ? "El pedido venció después de 24 horas"
                            : "Se agotaron los 3 intentos de este pedido"}
                      </h3>
                      <p>
                        Vuelve a tu carrito para revisar la selección y
                        confirmar un nuevo pedido.
                      </p>
                    </div>
                  ) : (
                    <form
                      id="payment-form"
                      onSubmit={submit}
                      className="payment-form"
                      autoComplete="off"
                    >
                      <div className="payment-method-label">
                        <Icon name="card" />
                        <strong>Tarjeta de crédito o débito</strong>
                      </div>
                      <div className="payment-field-grid">
                        <div className="payment-number">
                          <Field
                            label="Número de tarjeta"
                            name="card_number"
                            value={values.card_number}
                            onChange={update}
                            required
                            autoComplete="off"
                            inputMode="numeric"
                            maxLength={19}
                            pattern="[0-9 ]{16,19}"
                            placeholder="1234 5678 9012 3456"
                            error={errors.card_number}
                            disabled={busy}
                          />
                        </div>
                        <Field
                          label="Vencimiento"
                          name="expiry"
                          value={values.expiry}
                          onChange={update}
                          required
                          autoComplete="off"
                          inputMode="numeric"
                          maxLength={5}
                          pattern="(0[1-9]|1[0-2])/[0-9]{2}"
                          placeholder="MM/AA"
                          error={errors.expiry}
                          disabled={busy}
                        />
                        <div className="field">
                          <label htmlFor="cvv">CVV</label>
                          <div className="field-control">
                            <input
                              id="cvv"
                              name="cvv"
                              type="password"
                              autoComplete="off"
                              inputMode="numeric"
                              required
                              pattern="[0-9]{3}"
                              maxLength={3}
                              value={values.cvv}
                              onChange={update}
                              disabled={busy}
                              aria-invalid={!!errors.cvv}
                              aria-describedby={
                                errors.cvv ? "cvv-error" : undefined
                              }
                            />
                          </div>
                          {errors.cvv && (
                            <p className="field-error" id="cvv-error">
                              {errors.cvv[0]}
                            </p>
                          )}
                        </div>
                        <div className="payment-holder">
                          <Field
                            label="Titular de la tarjeta"
                            name="holder_name"
                            value={values.holder_name}
                            onChange={update}
                            required
                            autoComplete="off"
                            maxLength={150}
                            placeholder="Nombre como aparece en la tarjeta"
                            error={errors.holder_name}
                            disabled={busy}
                          />
                        </div>
                      </div>
                      <p className="payment-attempts">
                        <Icon name="clock" size={17} /> Te quedan{" "}
                        {order.remaining_attempts} de 3 intentos para este
                        pedido.
                      </p>
                    </form>
                  )}
                  {!cards.length && (
                    <p className="alert alert-info">
                      No hay un método de pago disponible por el momento.
                    </p>
                  )}
                </section>
                {!order.superseded_at && order.payment_status !== "paid" && (
                  <button
                    type="button"
                    className="continue-shopping"
                    disabled={busy || cart.busy}
                    onClick={edit}
                  >
                    Modificar datos o productos del pedido
                  </button>
                )}
              </div>
              <aside className="shopping-surface checkout-summary">
                <h2>
                  <Icon name="receipt" size={29} /> Detalle del pedido
                </h2>
                {order.items.map((item) => (
                  <article className="order-history-item" key={item.product_id}>
                    <span className="order-quantity">{item.quantity} ×</span>
                    <div>
                      <strong>{item.name}</strong>
                      <small>{money(item.unit_price)} por unidad</small>
                    </div>
                    <b>{money(item.subtotal)}</b>
                  </article>
                ))}
                <CartTotals
                  data={{
                    total_quantity: order.items.reduce(
                      (sum, item) => sum + item.quantity,
                      0,
                    ),
                    subtotal: order.total,
                    total: order.total,
                  }}
                />
                {payable && (
                  <button
                    type="submit"
                    form="payment-form"
                    className="button button-primary cart-checkout"
                    disabled={
                      busy ||
                      cart.busy ||
                      !cards.length
                    }
                  >
                    <Icon name="lock" />
                    {busy ? "Confirmando pago…" : "Pagar " + money(order.total)}
                  </button>
                )}
                <p className="checkout-security">
                  <Icon name="shield" /> Pago protegido · validación en el
                  servidor
                </p>
                {order.payment_status === "paid" && (
                  <button
                    className="continue-shopping"
                    onClick={() => navigate("/pedidos/" + orderId)}
                  >
                    Ver pedido
                  </button>
                )}
              </aside>
            </div>
          </>
        )}
      </section>
    </div>
  );
}
