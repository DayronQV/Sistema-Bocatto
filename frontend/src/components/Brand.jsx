import Icon from "./Icon";

// La marca de BOCATTO aparece únicamente en su propio negocio.
export default function Brand({ tenant, large = false }) {
  const bocatto = tenant.slug === "bocatto";
  return (
    <span className={`business-brand ${large ? "brand-large" : ""}`}>
      {bocatto && <Icon name="chef" size={large ? 54 : 34} />}
      <strong>{tenant.name}</strong>
      {large && bocatto && <span className="brand-swoosh" />}
    </span>
  );
}
