import SecureImage from "./SecureImage";

// Cada negocio (tenant) se muestra con su propio nombre; BOCATTO es la plataforma, no un negocio.
export default function Brand({ tenant, large = false }) {
  return (
    <span className={`business-brand ${large ? "brand-large" : ""}`}>
      {tenant.logo_url && (
        <SecureImage className="business-logo" src={tenant.logo_url} alt="" />
      )}
      <strong>{tenant.name}</strong>
    </span>
  );
}
