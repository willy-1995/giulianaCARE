import React, { useState, useEffect, useRef } from "react";
import { useNavigate } from "react-router-dom";
import Navbar_Carematch from "./components/navbar_carematch";
import Footer from "./components/footer";
import { API_BASE } from "../assets/base_url";
import "./styles/main.scss";
import "./styles/carematch_dashboard.scss";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
  faCircleCheck,
  faComments,
  faHandshake,
  faPersonHalfDress,
  faEuroSign,
} from "@fortawesome/free-solid-svg-icons";

interface Profile {
  id: number;
  role: string;
  name: string;
  age?: number | null;
  price?: number | null;
  profile_text?: string;
  gender?: string;
  country?: string;
  region?: string;
  languages?: string;
  care_insurance_billing?: number;
  services?: string;
  conditions?: string;
}
interface Filters {
  region: string;
  country: string[];
  gender: string[];
  care_insurance_billing: string[];
  languages: string[];
  services: string[];
  condition: string;
  age_min: string;
  age_max: string;
  price_min: string;
  price_max: string;
}
const countries = ["Deutschland", "Österreich", "Schweiz"];
const genders = ["männlich", "weiblich", "divers"];
const languages = [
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
const services = [
  "Haushaltshilfe",
  "Besorgungen",
  "Putzen",
  "Aktivierung & Bewegung",
  "Zeit verbringen",
];
const emptyFilters: Filters = {
  region: "",
  country: [],
  gender: [],
  care_insurance_billing: [],
  languages: [],
  services: [],
  condition: "",
  age_min: "",
  age_max: "",
  price_min: "",
  price_max: "",
};

export default function CarematchDashboard() {
  const navigate = useNavigate();
  const [filters, setFilters] = useState<Filters>(emptyFilters);
  const [results, setResults] = useState<Profile[]>([]);
  const [offset, setOffset] = useState(0);
  const [hasMore, setHasMore] = useState(true);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [profileModal, setProfileModal] = useState(false);

  const controller = useRef<AbortController | null>(null);

  const requestId = useRef(0);

  const textChange = (e: React.ChangeEvent<HTMLInputElement>) =>
    setFilters((prev) => ({ ...prev, [e.target.name]: e.target.value }));

  const checkboxChange = (
    name:
      | "country"
      | "gender"
      | "care_insurance_billing"
      | "languages"
      | "services",
    value: string,
    checked: boolean,
  ) =>
    setFilters((prev) => ({
      ...prev,
      [name]: checked
        ? [...prev[name], value]
        : prev[name].filter((v) => v !== value),
    }));

  const resetFilters = () => setFilters({ ...emptyFilters });

  const paramsFor = (start: number) => {
    const p = new URLSearchParams({
      action: "search",
      limit: "10",
      offset: String(start),
    });
    [
      "region",
      "condition",
      "age_min",
      "age_max",
      "price_min",
      "price_max",
    ].forEach((k) => p.set(k, filters[k as keyof Filters] as string));
    filters.country.forEach((v) => p.append("country[]", v));
    filters.gender.forEach((v) => p.append("gender[]", v));
    filters.care_insurance_billing.forEach((v) =>
      p.append("care_insurance_billing[]", v),
    );
    filters.languages.forEach((v) => p.append("languages[]", v));
    filters.services.forEach((v) => p.append("services[]", v));
    return p;
  };

  const fetchResults = async (reset = false) => {
    if (!reset && loading) return;
    controller.current?.abort();
    const c = new AbortController();
    controller.current = c;
    const id = ++requestId.current;
    setLoading(true);
    setError("");
    try {
     const response = await fetch(
  `${API_BASE}/api/carematch_api.php?${paramsFor(reset ? 0 : offset)}`,
  {
    signal: c.signal,
  },
);
      const data = await response.json();
      if (!response.ok || !data.success)
        throw new Error(
          data.message || "Profile konnten nicht geladen werden.",
        );
      if (id !== requestId.current) return;
      const rows: Profile[] = Array.isArray(data.data) ? data.data : [];
      if (reset) {
        setResults(rows);
        setOffset(rows.length);
      } else {
        setResults((prev) => [...prev, ...rows]);
        setOffset((prev) => prev + rows.length);
      }
      setHasMore(rows.length === 10);
    } catch (e) {
      if (e instanceof Error && e.name === "AbortError") return;
      if (id === requestId.current)
        setError(e instanceof Error ? e.message : "Fehler beim Laden.");
    } finally {
      if (id === requestId.current) setLoading(false);
    }
  };

  useEffect(() => {
    fetchResults(true);
    return () => controller.current?.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [filters]);

  const group = (
    title: string,
    name:
      | "country"
      | "gender"
      | "care_insurance_billing"
      | "languages"
      | "services",
    options: string[],
    labelMap: Record<string, string> = {},
  ) => (
    <div className="filter-group">
      <label>{title}</label>
      <div className="multi-select-options">
        {options.map((v) => (
          <label key={v} className="multi-select-option">
            <input
              type="checkbox"
              checked={filters[name].includes(v)}
              onChange={(e) => checkboxChange(name, v, e.target.checked)}
            />
            {labelMap[v] || v}
          </label>
        ))}
      </div>
    </div>
  );

  const filterContent = () => (
    <>
      {group("Land:", "country", countries)}
      <div className="filter-group">
        <label>Postleitzahl:</label>
        <input
          name="region"
          value={filters.region}
          onChange={textChange}
          placeholder="z.B. 50954"
        />
      </div>
      {group("Geschlecht:", "gender", genders, {
        männlich: "Männlich",
        weiblich: "Weiblich",
        divers: "Divers",
      })}
      {group("Abrechnung Pflegekasse:", "care_insurance_billing", ["1", "0"], {
        "1": "Ja",
        "0": "Nein",
      })}
      {group("Sprachen:", "languages", languages)}
      {group("Leistungen:", "services", services)}
      <div className="filter-group">
        <label>Einschränkungen / Krankheiten:</label>
        <input
          name="condition"
          value={filters.condition}
          onChange={textChange}
          placeholder="z.B. Rollstuhl"
        />
      </div>
      <div className="filter-group">
        <label>Alter:</label>
        <div className="filter-range">
          <input
            type="number"
            min="0"
            name="age_min"
            value={filters.age_min}
            onChange={textChange}
            placeholder="Von"
          />
          <input
            type="number"
            min="0"
            name="age_max"
            value={filters.age_max}
            onChange={textChange}
            placeholder="Bis"
          />
        </div>
      </div>
      <div className="filter-group">
        <label>Stundensatz in Euro:</label>
        <div className="filter-range">
          <input
            type="number"
            min="0"
            step="0.50"
            name="price_min"
            value={filters.price_min}
            onChange={textChange}
            placeholder="Ab €"
          />
          <input
            type="number"
            min="0"
            step="0.50"
            name="price_max"
            value={filters.price_max}
            onChange={textChange}
            placeholder="Bis €"
          />
        </div>
      </div>
      <button
        type="button"
        className="filter-reset-button"
        onClick={resetFilters}
      >
        Filter zurücksetzen
      </button>
    </>
  );

  return (
    <div className="body-div">
      <Navbar_Carematch />
      <h2 className="carematch-heading">Alltagsassistenz finden</h2>
      <div className="carematch-content">
        <div className="filter-desktop">{filterContent()}</div>
        <div className="filter-mobile">{filterContent()}</div>
        <div className="results-div">
          {loading && results.length === 0 && <p>Profile werden geladen ...</p>}
          {error && <p className="error-text">{error}</p>}
          {!loading && results.length === 0 && !error && (
            <p>Keine Einträge gefunden.</p>
          )}
          {results.map((profile) => (
            <div key={profile.id} className="carematch-profile-result">
              <div className="profile-header">
                <div className="header-data">
                  <h4>
                    {profile.name}, {profile.age}
                  </h4>
                  <h5>
                    {profile.region || "Keine Angabe"},{" "}
                    {profile.country || "Keine Angabe"}
                  </h5>
                </div>
                <div className="header-insurance">
                  <span className="billing">
                    {profile.care_insurance_billing ? (
                      <>
                        Pflegekasse
                        <FontAwesomeIcon icon={faCircleCheck} />
                      </>
                    ) : (
                      ""
                    )}
                  </span>
                </div>
              </div>
              <div className="img-div">
                
              </div>

              <p>
                <b>
                  <FontAwesomeIcon icon={faPersonHalfDress} />
                  Geschlecht:{" "}
                </b>
                {profile.gender || "Keine Angabe"}
              </p>
              <p>
                <b>
                  <FontAwesomeIcon icon={faComments} /> Sprachen:{" "}
                </b>
                {profile.languages || "Keine Angabe"}
              </p>
              <p>
                <b>
                  <FontAwesomeIcon icon={faHandshake} /> Leistungen:{" "}
                </b>
                {profile.services || "Keine Angabe"}
              </p>
              <p>
                <b>
                  <FontAwesomeIcon icon={faEuroSign} /> Stundensatz:{" "}
                </b>
                {profile.price != null
                  ? `${Number(profile.price).toFixed(2).replace(".", ",")} € / Stunde`
                  : "Keine Angabe"}
              </p>

              <button
                type="button"
                onClick={() => navigate(`/carematch/profile/${profile.id}`)}
              >
                Profil ansehen
              </button>
            </div>
          ))}
          {hasMore && results.length > 0 && (
            <button
              type="button"
              onClick={() => fetchResults(false)}
              disabled={loading}
            >
              {loading ? "Wird geladen ..." : "Mehr laden (10 weitere)"}
            </button>
          )}
        </div>
      </div>
      <Footer />
      {/*MODALS */}
      {profileModal && (
        <div></div>

      )}

    </div>
  );
}
