import React, { useState } from "react";
import { Link } from "react-router-dom";
import { useNavigate, useLocation } from "react-router-dom";
import type { ApiResponse } from "../types/api";
import "./styles/main.scss";
//BASE URL
import { API_BASE } from "../assets/base_url";
import Navbar from "./components/navbar";
import Footer from "./components/footer";
import "./styles/registration.scss";
import { price1, price2, price3, corpName } from "../assets/constants";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faAngleRight } from "@fortawesome/free-solid-svg-icons";

function Registration() {
  const navigate = useNavigate();
  const [message, setMessage] = useState("");
  const location = useLocation();

  // Übergebene Nachricht aus dem Navigation-State abfangen (falls vorhanden)
  const deleteMessage = location.state?.message || message;

  // ===== STATES =====
  const [formData, setFormData] = useState({
    email: "",
    password: "",
    area_code: "",
    country: "",
    price: "",
    agb_accepted: false,
    institution_code: "",
  });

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

    try {
      console.log("Starte Registrierung:", `${API_BASE}/api/users_manager.php`);
      // 1. Account in deiner DB anlegen
      const response = await fetch(`${API_BASE}/api/users_manager.php`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(formData),
      });

      const result: ApiResponse = await response.json();

      if (result.success && result.token) {
        localStorage.setItem("token", result.token);

        // 2. Stripe Checkout-Session anfragen
        const stripeResponse = await fetch(
          `${API_BASE}/api/create_checkout_session.php`,
          {
            method: "POST",
            headers: {
              "Content-Type": "application/json",
              Authorization: `Bearer ${result.token}`,
            },
            body: JSON.stringify({
              price: formData.price,
              email: formData.email,
            }),
          },
        );

        const stripeResult = await stripeResponse.json();

        if (stripeResult.success && stripeResult.url) {
          setMessage("Registrierung erfolgreich! Leite zu Stripe weiter...");
          // 3. Zur Stripe Bezahlseite weiterleiten
          window.location.href = stripeResult.url;
          setMessage("");
        } else {
          setMessage(
            stripeResult.message || "Fehler beim Erstellen der Bezahlseite.",
          );
        }
      } else {
        setMessage(result.message);
      }
    } catch (error) {
      setMessage(error instanceof Error ? error.message : "Serverfehler");
    }
  };

  return (
    <div className="body-div registration-div">
      <Navbar />
      <div className="distance-div">
        <div className="deleteMessage">{deleteMessage}</div>
        <form onSubmit={registHandler} className="regist-form">
          <h1>Registrierung</h1>

          <select
            name="price"
            value={formData.price}
            onChange={handleChange}
            className="regist_select"
            required
          >
            <option value="" disabled hidden>
              Betreuungspaket wählen
            </option>
            <option value="sicherheit">
              Sicherheit {price1}€ - 1 Anruf pro Tag
            </option>
            <option value="gutBetreut">
              Gut bretreut {price2}€ - 2 Anrufe pro Tag
            </option>
            <option value="rundumSorglos">
              Rundum Sorglos {price3}€ - 3 Anrufe pro Tag
            </option>
          </select>

          <select
            name="country"
            value={formData.country}
            onChange={handleChange}
            className="regist_select"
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
            placeholder="Postleitzahl"
            name="area_code"
            value={formData.area_code}
            onChange={handleChange}
            required
          />

          <p className="institution-info">
            Registrierst du dich über eine Einrichtung? Falls ja, hier den
            Einrichtungscode eingeben:
          </p>
          <input
            type="text"
            name="institution_code"
            placeholder="Einrichtungscode (optional)"
            value={formData.institution_code}
            onChange={handleChange}
          />

          <input
            type="email"
            name="email"
            placeholder="E-Mail"
            value={formData.email}
            onChange={handleChange}
            required
          />

          <input
            type="password"
            name="password"
            placeholder="Passwort"
            value={formData.password}
            onChange={handleChange}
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

          <button disabled={!isPasswordValid || !formData.agb_accepted}>
            Jetzt Registrieren
          </button>
        </form>
        {/**
        
<Link to={"/institution_registration"}>
          <button className="institution-button">
            Als Einrichtung registrieren <FontAwesomeIcon icon={faAngleRight} />
          </button>
        </Link>


         */}
      </div>

      <Footer />
    </div>
  );
}

export default Registration;
