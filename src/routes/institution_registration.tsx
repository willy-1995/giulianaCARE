import React, { useEffect, useRef, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import type { ApiResponse } from "../types/api";
import "./styles/main.scss";
//BASE URL
import { API_BASE } from "../assets/base_url";
import Navbar from "./components/navbar";
import Footer from "./components/footer";
import "./styles/registration.scss";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faAngleRight } from "@fortawesome/free-solid-svg-icons";

function InstitutionRegistration() {
  const navigate = useNavigate();
  const [message, setMessage] = useState("");
  const [isSubmitted, setIsSubmitted] = useState(false);
  const redirectTimeoutRef = useRef<number | null>(null);
  const location = useLocation();

  // Übergebene Nachricht aus dem Navigation-State abfangen (falls vorhanden)
  const deleteMessage = location.state?.message || message;

  // ===== STATES =====
  const [formData, setFormData] = useState({
    company_name: "",
    institution_type: "",
    country: "",
    address: "",
    email: "",
    password: "",
    agb_accepted: false,
  });

  useEffect(() => {
    return () => {
      if (redirectTimeoutRef.current !== null) {
        window.clearTimeout(redirectTimeoutRef.current);
      }
    };
  }, []);

  const handleChange = (
    e: React.ChangeEvent<
      HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement
    >,
  ) => {
    const target = e.target;
    const { name, value } = target;

    const newValue =
      target instanceof HTMLInputElement && target.type === "checkbox"
        ? target.checked
        : value;

    setFormData((prev) => ({
      ...prev,
      [name]: newValue,
    }));
  };

  const isPasswordValid = formData.password.length >= 8;

  // ===== FUNCTIONS =====
  const registHandler = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (isSubmitted) return;

    setMessage("");

    try {
      const response = await fetch(`${API_BASE}/api/institution_manager.php`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(formData),
      });

      const result: ApiResponse = await response.json();

      if (result.success) {
        setIsSubmitted(true);
        const successText =
          result.message ||
          "Einrichtung erfolgreich registriert. Du wirst in 3 Sekunden zum Login weitergeleitet...";
        setMessage(successText);

        redirectTimeoutRef.current = window.setTimeout(() => {
          navigate("/login", {
            state: {
              message: successText,
            },
          });
        }, 3000);
      } else {
        setMessage(result.message || "Registrierung fehlgeschlagen.");
      }
    } catch (error) {
      setMessage(error instanceof Error ? error.message : "Serverfehler");
    }
  };

  return (
    <div className="body-div registration-div">
      <Navbar />
      <div className="distance-div">
        {message}
        {deleteMessage && <div className="deleteMessage">{deleteMessage}</div>}
        {message && !deleteMessage && (
          <div className="info-message">{message}</div>
        )}

        <form onSubmit={registHandler} className="regist-form">
          <h1>
            Einrichtungs- <br /> registrierung
          </h1>

          <input
            type="text"
            name="company_name"
            placeholder="Firmenname"
            value={formData.company_name}
            onChange={handleChange}
            disabled={isSubmitted}
            required
          />

          <select
            name="institution_type"
            value={formData.institution_type}
            onChange={handleChange}
            className="regist_select"
            disabled={isSubmitted}
            required
          >
            <option value="" disabled hidden>
              Einrichtungsart wählen
            </option>
            <option value="Pflegedienst">Pflegedienst</option>
            <option value="Tagespflege">Tagespflege</option>
            <option value="Seniorenwohnung">Seniorenwohnung</option>
          </select>

          <select
            name="country"
            value={formData.country}
            onChange={handleChange}
            className="regist_select"
            disabled={isSubmitted}
            required
          >
            <option value="" disabled hidden>
              Land wählen
            </option>
            <option value="Deutschland">Deutschland</option>
            <option value="Österreich">Österreich</option>
            <option value="Schweiz">Schweiz</option>
          </select>

          <input
            type="text"
            name="address"
            placeholder="Adresse"
            value={formData.address}
            onChange={handleChange}
            disabled={isSubmitted}
            required
          />

          <input
            type="email"
            name="email"
            placeholder="E-Mail"
            value={formData.email}
            onChange={handleChange}
            disabled={isSubmitted}
            required
          />

          <input
            type="password"
            name="password"
            placeholder="Passwort"
            value={formData.password}
            onChange={handleChange}
            disabled={isSubmitted}
            required
          />

          {!isPasswordValid && formData.password.length > 0 && (
            <p className="error-text">Min. 8 Zeichen benötigt.</p>
          )}

          <label className="checkbox-label">
            <input
              type="checkbox"
              name="agb_accepted"
              checked={formData.agb_accepted}
              onChange={handleChange}
              disabled={isSubmitted}
              required
              className="regist-check"
            />
            Ich akzeptiere die{" "}
            <a href="/termsAndConditions" target="_blank">
              AGB
            </a>{" "}
            und die{" "}
            <a href="/datasecurity" target="_blank">
              Datenschutzerklärung
            </a>
            .
          </label>

          <button
            disabled={!isPasswordValid || !formData.agb_accepted || isSubmitted}
          >
            {isSubmitted ? "Weiterleitung..." : "Jetzt Registrieren"}
            <FontAwesomeIcon icon={faAngleRight} />
          </button>
        </form>
      </div>

      <Footer />
    </div>
  );
}

export default InstitutionRegistration;
