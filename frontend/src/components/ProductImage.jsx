import Icon from "./Icon";
import SecureImage from "./SecureImage";

export default function ProductImage({ product, ...props }) {
  const placeholder = (
    <div
      className="product-image-placeholder"
      role="img"
      aria-label={`${product.name}, sin fotografía`}
    >
      <Icon name="burger" size={56} />
    </div>
  );

  return (
    <SecureImage
      src={product.image_url}
      alt={product.name}
      loading="lazy"
      fallback={placeholder}
      {...props}
    />
  );
}
