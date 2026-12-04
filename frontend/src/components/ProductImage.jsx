import Icon from "./Icon";

export default function ProductImage({ product, ...props }) {
  return product.image_url ? (
    <img src={product.image_url} alt={product.name} loading="lazy" {...props} />
  ) : (
    <div
      className="product-image-placeholder"
      role="img"
      aria-label={`${product.name}, sin fotografía`}
    >
      <Icon name="burger" size={56} />
    </div>
  );
}
