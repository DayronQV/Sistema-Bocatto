import { useEffect, useState } from "react";
import { isProtectedImage, loadProtectedImage } from "../services/protectedImage";

const PIXEL = "data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==";

// Muestra una imagen; si es de la API (protegida con token) la descarga con la cabecera Authorization.
export default function SecureImage({ src, fallback = null, alt = "", ...props }) {
  const protectedSrc = isProtectedImage(src);
  const [loaded, setLoaded] = useState({ src: null, url: null });

  useEffect(() => {
    if (!protectedSrc) return undefined;
    let active = true;
    loadProtectedImage(src)
      .then((url) => active && setLoaded({ src, url }))
      .catch(() => active && setLoaded({ src, url: null }));
    return () => {
      active = false;
    };
  }, [src, protectedSrc]);

  if (!src) return fallback;
  if (!protectedSrc) return <img src={src} alt={alt} {...props} />;
  if (loaded.src === src && loaded.url === null) return fallback;

  return <img src={loaded.src === src ? loaded.url : PIXEL} alt={alt} {...props} />;
}
