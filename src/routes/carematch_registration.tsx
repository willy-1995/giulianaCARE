import React, { useState } from "react";
import { useNavigate } from "react-router-dom";
import Navbar_Carematch from "./components/navbar_carematch";
import Footer from "./components/footer";
import { API_BASE } from "../assets/base_url";
import "./styles/registration.scss";

export default function CarematchRegistration() {
  const [formData, setFormData] = useState({
    email: "",
    password: "",
    role: "seeker",
    name: "",
    birthday: "",
    price: "",
    profile_text: "",
    gender: "",
    country: "",
    region: "",
    languages: [] as string[],
    care_insurance_billing: 0,
    services: [] as string[],
    conditions: "",
    agb_accepted: false,
  });
  const [error, setError] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const navigate = useNavigate();

  const languageOptions = [
    "Deutsch",
    "Englisch",
    "Französisch",
    "Polnisch",
    "Russisch",
    "Ukrainisch",
    "Italienisch",
    "Spanisch",
    "Türkisch",
    "Arabisch",
  ];
  const serviceOptions = [
    "Haushaltshilfe",
    "Besorgungen",
    "Putzen",
    "Aktivierung & Bewegung",
    "Zeit verbringen",
  ];

  const handleChange = (
    e: React.ChangeEvent<
      HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement
    >,
  ) => {
    const { name, value, type } = e.target;
    if (type === "checkbox") {
      const checked = (e.target as HTMLInputElement).checked;
      setFormData((prev) => ({
        ...prev,
        [name]: name === "agb_accepted" ? checked : checked ? 1 : 0,
      }));
      return;
    }
    setFormData((prev) => ({ ...prev, [name]: value }));
  };

  const handleMultiSelect = (
    name: "languages" | "services",
    value: string,
    checked: boolean,
  ) => {
    setFormData((prev) => ({
      ...prev,
      [name]: checked
        ? [...prev[name], value]
        : prev[name].filter((item) => item !== value),
    }));
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError("");
    if (formData.role === "caregiver" && !formData.price.trim()) {
      setError("Bitte gib deinen Stundensatz an.");
      return;
    }
    setSubmitting(true);
    try {
      const payload = {
        ...formData,
        languages: formData.languages.join(", "),
        services:
          formData.role === "caregiver" ? formData.services.join(", ") : "",
        care_insurance_billing:
          formData.role === "caregiver" ? formData.care_insurance_billing : 0,
        price: formData.role === "caregiver" ? Number(formData.price) : null,
        profile_text: formData.profile_text.trim(),
      };
      const response = await fetch(
        `${API_BASE}/api/carematch_api.php?action=register`,
        {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(payload),
        },
      );
      const raw = await response.text();
      let data: any;
      try {
        data = JSON.parse(raw);
      } catch {
        throw new Error("Ungültige Serverantwort: " + raw.slice(0, 200));
      }
      if (!response.ok || !data.success)
        throw new Error(data.message || "Registrierung fehlgeschlagen.");
      localStorage.setItem("token", data.token);
      navigate("/carematch_profile");
    } catch (err) {
      console.error("Registrierungsfehler:", err);
      setError(err instanceof Error ? err.message : "Verbindungsfehler.");
    } finally {
      setSubmitting(false);
    }
  };

  const isPasswordValid = formData.password.length >= 8;
  return (
    <div>
      <Navbar_Carematch />
      {error && <p className="error-text">{error}</p>}
      <div className="distance-div">
        <form onSubmit={handleSubmit} className="carematch-regist-form">
          <h1>Registrierung</h1>
          <label>
            Registrieren als:
            <select name="role" value={formData.role} onChange={handleChange}>
              <option value="seeker">Ich suche Alltagsassistenz</option>
              <option value="caregiver">Ich biete Alltagsassistenz</option>
            </select>
          </label>
          <label>
            Vor- und Nachname:
            <input
              type="text"
              name="name"
              placeholder="Vor- und Nachname"
              value={formData.name}
              onChange={handleChange}
              required
            />
          </label>
          <label>
            Geburtsdatum:
            <input
              type="date"
              name="birthday"
              value={formData.birthday}
              onChange={handleChange}
              max={new Date().toISOString().slice(0, 10)}
              required
            />
          </label>
          {formData.role === "caregiver" && (
            <label>
              Stundensatz in Euro:
              <input
                type="number"
                name="price"
                min="0"
                step="0.50"
                placeholder="z.B. 18,00"
                value={formData.price}
                onChange={handleChange}
                required
              />
              <small>Preis pro Stunde.</small>
            </label>
          )}
          <label>
            Über mich:
            <textarea
              name="profile_text"
              placeholder="Erzähle kurz etwas über dich ..."
              value={formData.profile_text}
              onChange={handleChange}
              maxLength={500}
              rows={10}
            />
            <small>{formData.profile_text.length}/500 Zeichen</small>
          </label>
          <label>
            Land wählen:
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
          </label>
          <label>
            Postleitzahl:
            <input
              type="text"
              name="region"
              placeholder="Postleitzahl"
              value={formData.region}
              onChange={handleChange}
              required
            />
          </label>
          <label>
            Geschlecht wählen:
            <select
              name="gender"
              value={formData.gender}
              onChange={handleChange}
            >
              <option value="">Bitte Geschlecht wählen</option>
              <option value="männlich">Männlich</option>
              <option value="weiblich">Weiblich</option>
              <option value="divers">Divers</option>
            </select>
          </label>
          <label>Sprachen:</label>
          <div className="multi-select-options">
            {languageOptions.map((language) => (
              <label key={language} className="multi-select-option">
                <input
                  className="multi-check"
                  type="checkbox"
                  checked={formData.languages.includes(language)}
                  onChange={(e) =>
                    handleMultiSelect("languages", language, e.target.checked)
                  }
                />
                {language}
              </label>
            ))}
          </div>
          {formData.role === "caregiver" && (
            <>
              <div className="multi-select-group">
                <label>Welche Leistungen bieten Sie an?</label>
                <div className="multi-select-options">
                  {serviceOptions.map((service) => (
                    <label key={service} className="multi-select-option">
                      <input
                        type="checkbox"
                        checked={formData.services.includes(service)}
                        onChange={(e) =>
                          handleMultiSelect(
                            "services",
                            service,
                            e.target.checked,
                          )
                        }
                      />
                      {service}
                    </label>
                  ))}
                </div>
              </div>
              <label className="care-check-label">
                <input
                  type="checkbox"
                  name="care_insurance_billing"
                  checked={formData.care_insurance_billing === 1}
                  onChange={handleChange}
                />
                <div className="label-sub">
                  <b>Abrechnung mit Pflegekasse möglich</b>
                  <p>
                    (Basisqualifikation zur Alltagsbegleitung nach § 45a SGB XI
                    benötigt!)
                  </p>
                </div>
              </label>
            </>
          )}
          <label>
            E-Mail-Adresse:
            <input
              type="email"
              name="email"
              placeholder="E-Mail"
              value={formData.email}
              onChange={handleChange}
              required
            />
          </label>
          <label id="cm-pw">
            Passwort:
            <input
              type="password"
              name="password"
              placeholder="Passwort"
              value={formData.password}
              onChange={handleChange}
              required
              minLength={8}
            />
          </label>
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
            <a href="/termsAndConditions" target="_blank" rel="noreferrer">
              AGB
            </a>{" "}
            und die{" "}
            <a href="/datasecurity" target="_blank" rel="noreferrer">
              Datenschutzerklärung
            </a>
            .
          </label>
          <button
            disabled={!isPasswordValid || !formData.agb_accepted || submitting}
          >
            {submitting ? "Registrierung läuft ..." : "Jetzt Registrieren"}
          </button>
        </form>
      </div>
      <Footer />
    </div>
  );
}
