import { useState } from "react";
import Icon from "./Icon";
import { downloadFile } from "../services/api";

// Descarga el comprobante en PDF de un pedido pagado.
export default function InvoiceButton({ path, orderId }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  async function download() {
    setBusy(true);
    setError("");
    try {
      await downloadFile(path, `Comprobante-pedido-${orderId}.pdf`);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <button className="button button-quiet" onClick={download} disabled={busy}>
        <Icon name="receipt" size={18} />
        {busy ? "Preparando…" : "Descargar comprobante"}
      </button>
      {error && (
        <span role="alert" className="invoice-error">
          {error}
        </span>
      )}
    </>
  );
}
