export const money = (value) =>
  new Intl.NumberFormat("en-US", { style: "currency", currency: "USD" }).format(
    Number(value),
  );
export function categoryEmoji(name = "") {
  const value = name.toLowerCase();
  if (value.includes("pizza")) return "🍕";
  if (value.includes("hamburg")) return "🍔";
  if (value.includes("papas") || value.includes("acompañ")) return "🍟";
  if (value.includes("bebida")) return "🥤";
  return "🍽️";
}
export function queryString(values) {
  const params = new URLSearchParams();
  Object.entries(values).forEach(([key, value]) => {
    if (value !== "" && value !== null && value !== undefined)
      params.set(key, String(value));
  });
  return params.toString();
}
