import { useState } from "react";
import Icon from "./Icon";

export default function Field({
  label,
  name,
  error,
  icon,
  type = "text",
  ...props
}) {
  const [visible, setVisible] = useState(false);
  const password = type === "password";

  return (
    <div className="field">
      <label htmlFor={name}>
        {icon && <Icon name={icon} size={20} />}
        {label}
      </label>
      <div className={`field-control ${error ? "field-invalid" : ""}`}>
        <input
          id={name}
          name={name}
          type={password && visible ? "text" : type}
          aria-invalid={Boolean(error)}
          aria-describedby={error ? `${name}-error` : undefined}
          {...props}
        />
        {password && (
          <button
            className="eye-button"
            type="button"
            aria-label={visible ? "Ocultar contraseña" : "Mostrar contraseña"}
            onClick={() => setVisible(!visible)}
          >
            <Icon name={visible ? "eyeOff" : "eye"} />
          </button>
        )}
      </div>
      {error && (
        <p className="field-error" id={`${name}-error`}>
          {Array.isArray(error) ? error[0] : error}
        </p>
      )}
    </div>
  );
}
