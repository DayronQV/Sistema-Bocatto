import { useEffect, useRef, useState } from "react";
import Field from "../components/Field";
import Icon from "../components/Icon";
import ProductImage from "../components/ProductImage";
import { money } from "../components/catalog";
import { api } from "../services/api";

const emptyProduct = {
  name: "",
  category_id: "",
  price: "",
  description: "",
  is_active: true,
  is_available: true,
};
export default function ProductEditorPage({ tenant, productId, navigate }) {
  const [values, setValues] = useState(emptyProduct),
    [categories, setCategories] = useState([]),
    [recent, setRecent] = useState([]);
  const [file, setFile] = useState(null),
    [preview, setPreview] = useState(""),
    [existingImage, setExistingImage] = useState(null),
    [removeImage, setRemoveImage] = useState(false);
  const [errors, setErrors] = useState({}),
    [error, setError] = useState(""),
    [loading, setLoading] = useState(true),
    [busy, setBusy] = useState(false),
    [dragging, setDragging] = useState(false);
  const fileInput = useRef(null);
  const bocatto = tenant.slug === "bocatto";
  useEffect(() => {
    const controller = new AbortController();
    Promise.all([
      api("/admin/categories", { signal: controller.signal }),
      api("/admin/products?sort=recent", {
        signal: controller.signal,
        raw: true,
      }),
      productId
        ? api(`/admin/products/${productId}`, { signal: controller.signal })
        : Promise.resolve(null),
    ])
      .then(([categoryData, productData, product]) => {
        setCategories(categoryData);
        setRecent(
          productData.data
            .filter((item) => item.id !== Number(productId))
            .slice(0, 4),
        );
        if (product) {
          setValues({
            name: product.name,
            category_id: String(product.category.id),
            price: product.price,
            description: product.description || "",
            is_active: product.is_active,
            is_available: product.is_available,
          });
          setExistingImage(product.image_url);
        }
      })
      .catch((err) => {
        if (err.name !== "AbortError")
          setError(
            err.status === 404
              ? "No encontramos ese producto en tu negocio."
              : "No pudimos cargar el formulario. Recarga la página e intenta nuevamente.",
          );
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [productId]);
  useEffect(() => {
    if (!file) {
      setPreview("");
      return;
    }
    const url = URL.createObjectURL(file);
    setPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [file]);
  function update(event) {
    setValues((current) => ({
      ...current,
      [event.target.name]:
        event.target.type === "checkbox"
          ? event.target.checked
          : event.target.value,
    }));
  }
  function pickFile(image) {
    if (!image) return;
    if (!["image/png", "image/jpeg", "image/webp"].includes(image.type)) {
      setErrors((current) => ({
        ...current,
        image: ["Selecciona una imagen PNG, JPG o WEBP."],
      }));
      return;
    }
    if (image.size > 5 * 1024 * 1024) {
      setErrors((current) => ({
        ...current,
        image: ["La imagen no debe superar 5 MB."],
      }));
      return;
    }
    setFile(image);
    setRemoveImage(false);
    setErrors((current) => ({ ...current, image: null }));
  }
  function removePhoto() {
    setFile(null);
    setRemoveImage(true);
    if (fileInput.current) fileInput.current.value = "";
  }
  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    setError("");
    const data = new FormData();
    Object.entries(values).forEach(([key, value]) =>
      data.append(
        key,
        typeof value === "boolean" ? (value ? "1" : "0") : value,
      ),
    );
    if (file) data.append("image", file);
    else if (removeImage) data.append("remove_image", "1");
    // PHP recibe los archivos por POST; Laravel interpreta el cambio mediante _method.
    if (productId) data.append("_method", "PATCH");
    try {
      await api(
        productId ? `/admin/products/${productId}` : "/admin/products",
        { method: "POST", data },
      );
      navigate("/admin/productos?guardado=1");
    } catch (err) {
      setErrors(err.errors || {});
      setError(
        err.status === 422
          ? "Revisa los campos señalados antes de guardar."
          : err.message,
      );
    } finally {
      setBusy(false);
    }
  }
  const image = preview || (!removeImage ? existingImage : null);
  if (loading)
    return (
      <div className="catalog-loading" role="status">
        <span className="loader" />
        Preparando el formulario…
      </div>
    );
  return (
    <>
      <div className="admin-breadcrumb">
        <button onClick={() => navigate("/cuenta")} aria-label="Mi cuenta">
          <Icon name="home" size={19} />
        </button>
        <Icon name="chevron" size={13} />
        <button onClick={() => navigate("/admin/productos")}>Productos</button>
        <Icon name="chevron" size={13} />
        <span>{productId ? "Editar producto" : "Registrar producto"}</span>
      </div>
      <header
        className={`catalog-admin-heading editor-heading ${bocatto ? "bocatto-editor-heading" : ""}`}
      >
        <span className="heading-icon">
          <Icon name="burger" size={39} />
        </span>
        <div>
          <h1>{productId ? "Editar producto" : "Registrar producto"}</h1>
          <p>
            {productId
              ? "Actualiza los detalles de tu producto."
              : "Agrega un nuevo producto a tu menú."}
          </p>
        </div>
        {bocatto && <img src="/brands/bocatto/menu-burger.png" alt="" />}
      </header>
      {error && (
        <div role="alert" className="alert alert-error">
          {error}
        </div>
      )}
      {!categories.length && (
        <div className="alert alert-info">
          Primero necesitas una categoría para organizar tu producto.{" "}
          <button onClick={() => navigate("/admin/categorias")}>
            Crear categoría
          </button>
        </div>
      )}
      <div className="product-editor-layout">
        <section className="surface product-editor-surface">
          <header className="editor-card-heading">
            <Icon name="info" size={27} />
            <h2>Información del producto</h2>
          </header>
          <form onSubmit={submit} aria-busy={busy}>
            <div className="product-editor-fields">
              <div className="product-text-fields">
                <Field
                  name="name"
                  label={
                    <>
                      Nombre del producto{" "}
                      <span className="required-mark">*</span>
                    </>
                  }
                  required
                  maxLength={150}
                  value={values.name}
                  onChange={update}
                  error={errors.name}
                  placeholder="Ej. Pizza Pepperoni"
                />
                <div className="product-price-category">
                  <div className="field">
                    <label htmlFor="category_id">
                      Categoría <span className="required-mark">*</span>
                    </label>
                    <select
                      id="category_id"
                      name="category_id"
                      required
                      value={values.category_id}
                      onChange={update}
                      aria-invalid={!!errors.category_id}
                      aria-describedby={
                        errors.category_id ? "category-error" : undefined
                      }
                    >
                      <option value="">Selecciona una categoría</option>
                      {categories.map((category) => (
                        <option key={category.id} value={category.id}>
                          {category.name}
                          {category.is_active ? "" : " (inactiva)"}
                        </option>
                      ))}
                    </select>
                    {errors.category_id && (
                      <p className="field-error" id="category-error">
                        {errors.category_id[0]}
                      </p>
                    )}
                  </div>
                  <Field
                    name="price"
                    label={
                      <>
                        Precio en USD <span className="required-mark">*</span>
                      </>
                    }
                    type="number"
                    min="0.01"
                    max="9999999999.99"
                    step="0.01"
                    required
                    value={values.price}
                    onChange={update}
                    error={errors.price}
                    placeholder="0.00"
                  />
                </div>
                <div className="field">
                  <label htmlFor="description">Descripción</label>
                  <textarea
                    id="description"
                    name="description"
                    rows={4}
                    maxLength={5000}
                    value={values.description}
                    onChange={update}
                    placeholder="Cuéntanos qué hace especial a este producto…"
                    aria-invalid={!!errors.description}
                  />
                  {errors.description && (
                    <p className="field-error">{errors.description[0]}</p>
                  )}
                </div>
                <div className="availability-control">
                  <h3>Disponibilidad</h3>
                  <label className="switch-label">
                    <input
                      className="switch-input"
                      type="checkbox"
                      name="is_available"
                      checked={values.is_available}
                      onChange={update}
                    />
                    Producto disponible
                  </label>
                  <p className="form-hint">
                    Puedes cambiarla cuando el producto deje de estar
                    disponible.
                  </p>
                </div>
                {productId && (
                  <label className="checkbox-label">
                    <input
                      type="checkbox"
                      name="is_active"
                      checked={values.is_active}
                      onChange={update}
                    />
                    Producto activo en el catálogo
                  </label>
                )}
                {categories.find(
                  (category) => String(category.id) === values.category_id,
                )?.is_active === false && (
                  <p className="form-hint">
                    Esta categoría está inactiva. El producto no aparecerá en el
                    catálogo de los clientes.
                  </p>
                )}
              </div>
              <div className="product-image-field">
                <h3>
                  Imagen del producto{" "}
                  <span className="text-muted">(opcional)</span>
                </h3>
                <input
                  id="product-image"
                  ref={fileInput}
                  className="visually-hidden"
                  type="file"
                  accept="image/png,image/jpeg,image/webp"
                  onChange={(event) => pickFile(event.target.files?.[0])}
                  aria-label="Seleccionar imagen del producto"
                  aria-describedby="image-rules"
                />
                <label
                  htmlFor="product-image"
                  className={`image-dropzone ${dragging ? "dragging" : ""}`}
                  tabIndex={0}
                  role="button"
                  onKeyDown={(event) => {
                    if (event.key === "Enter" || event.key === " ") {
                      event.preventDefault();
                      fileInput.current.click();
                    }
                  }}
                  onDragOver={(event) => {
                    event.preventDefault();
                    setDragging(true);
                  }}
                  onDragLeave={() => setDragging(false)}
                  onDrop={(event) => {
                    event.preventDefault();
                    setDragging(false);
                    pickFile(event.dataTransfer.files?.[0]);
                  }}
                >
                  <Icon name="photo" size={42} />
                  <strong>
                    Arrastra una imagen aquí
                    <br />o haz clic para seleccionar
                  </strong>
                  <small id="image-rules">
                    PNG, JPG o WEBP (máx. 5 MB)
                    <br />
                    Hasta 4096 × 4096 píxeles
                  </small>
                </label>
                {errors.image && (
                  <p role="alert" className="field-error">
                    {errors.image[0]}
                  </p>
                )}
                {image ? (
                  <div className="product-image-preview">
                    <img src={image} alt="Vista previa del producto" />
                    <button
                      className="icon-button"
                      type="button"
                      onClick={removePhoto}
                      aria-label="Quitar imagen"
                    >
                      <Icon name="trash" size={20} />
                    </button>
                  </div>
                ) : (
                  <p className="image-empty-hint">
                    Una buena foto abre el apetito.
                  </p>
                )}
              </div>
            </div>
            <footer className="editor-form-actions">
              <button
                type="button"
                className="button button-outline"
                disabled={busy}
                onClick={() => navigate("/admin/productos")}
              >
                Cancelar
              </button>
              <button
                className="button button-primary"
                disabled={busy || !categories.length}
              >
                <Icon name="save" size={21} />
                {busy
                  ? "Guardando…"
                  : productId
                    ? "Guardar cambios"
                    : "Guardar producto"}
              </button>
            </footer>
          </form>
        </section>
        <aside className="surface recent-products">
          <h2>
            <Icon name="clock" size={27} />
            Productos recientes
          </h2>
          {recent.length === 0 ? (
            <p className="form-hint">
              Tus productos recién registrados aparecerán aquí.
            </p>
          ) : (
            <div>
              {recent.map((product) => (
                <button
                  key={product.id}
                  className="recent-product"
                  onClick={() =>
                    navigate(`/admin/productos/${product.id}/editar`)
                  }
                >
                  <ProductImage product={product} />
                  <span>
                    <strong>{product.name}</strong>
                    <small>{product.category.name}</small>
                    <span
                      className={`availability ${product.can_order ? "" : "unavailable"}`}
                    >
                      {product.can_order ? "Disponible" : "No disponible"}
                    </span>
                  </span>
                  <b>{money(product.price)}</b>
                </button>
              ))}
            </div>
          )}
        </aside>
      </div>
    </>
  );
}
