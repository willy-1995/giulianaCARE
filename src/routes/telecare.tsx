import React, { useState, useEffect, useRef } from "react";
import { Link } from "react-router-dom";
import { useNavigate } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faWhatsapp } from "@fortawesome/free-brands-svg-icons";
import {
  faTimes,
  faCheck,
  faPhone,
  faEnvelope,
  faXmark,
  faThumbsUp,
  faUsers,
  faPhoneVolume,
  faTriangleExclamation,
  faHandHoldingHeart,
  faShieldHalved,
  faRobot,
  faCircleQuestion,
  faHandshakeAngle,
  faHeart,
} from "@fortawesome/free-solid-svg-icons";
import Navbar from "./components/navbar";
import Footer from "./components/footer";
import TestCallForm from "../assets/testCallForm";
import "./styles/main.scss";
import "./styles/telecare.scss";
import { loadClients } from "../assets/loader";
import { loadVapiStats } from "../assets/loader";
import { price1, price2, price3, corpName } from "../assets/constants";

function TeleCare() {
  const [isOpen, setIsOpen] = useState(false);
  const [mobileMenue, setMobileMenue] = useState(false);
  const [currentSlide, setCurrentSlide] = useState(0);
  const [modal, setModal] = useState(false);

  // State & Bilder-Array für die Mobile-Image-Slideshow
  const [currentImageIndex, setCurrentImageIndex] = useState(0);

  const getAssetUrl = (path: string) => `${import.meta.env.BASE_URL}${path}`;

  const mobileImages = [
    getAssetUrl("media/grandma_tel.png"),
    getAssetUrl("media/team.png"),
    getAssetUrl("media/woman.jpg"),
  ];

  // 1. Zielwerte aus der API
  const [targetCount, setTargetCount] = useState<number>(14);
  const [targetMinutes, setTargetMinutes] = useState<number>(0);

  // 2. Die animierten Werte für die Anzeige
  const [displayCount, setDisplayCount] = useState<number>(0);
  const [displayMinutes, setDisplayMinutes] = useState<number>(0);

  // Ref für das HTML-Element (zum Erkennen des Scrollens)
  const statsRef = useRef<HTMLDivElement>(null);

  // Ref um sicherzustellen, dass die Animation nur einmal abläuft
  const hasAnimated = useRef<boolean>(false);

  // SLIDESHOW TEXT
  const slidesData = [
    "Tägliche Betreuungsanrufe, Medikamenten- und Terminerinnerungen. 365 Tage",
    "Keine Extra-Geräte. Keine Installation. Die betreute Person muss nur den Hörer abnehmen!",
    "Sorgen Sie präventiv für die Eigenständigkeit ihres Senioren",
    "Hohe Datenschutzvorkehrungen und Serverstandort in Deutschland",
  ];

  const navigate = useNavigate();

  // TIMER SLIDESHOW PHRASES
  useEffect(() => {
    const timer = setInterval(() => {
      setCurrentSlide((prevSlide) => (prevSlide + 1) % slidesData.length);
    }, 10000);

    return () => clearInterval(timer);
  }, [slidesData.length]);

  // TIMER SLIDESHOW IMAGES MOBILE
  useEffect(() => {
    const imageTimer = setInterval(() => {
      setCurrentImageIndex(
        (prevIndex) => (prevIndex + 1) % mobileImages.length,
      );
    }, 6000);

    return () => clearInterval(imageTimer);
  }, [mobileImages.length]);

  //LOAD STATS
  // A) Daten aus der API laden (Klienten-Anzahl & Vapi-Minuten)
  useEffect(() => {
    const fetchStatsData = async () => {
      // 1. Klienten laden
      const clientResult = await loadClients(() => {});
      if (
        clientResult &&
        clientResult.success &&
        Array.isArray(clientResult.data)
      ) {
        const realCount = clientResult.data.length;
        setTargetCount(realCount >= 15 ? realCount : 14);
      }

      // 2. Vapi-Minuten laden
      const vapiResult = await loadVapiStats();
      if (vapiResult && vapiResult.success) {
        setTargetMinutes(vapiResult.totalMinutes || 0);
      }
    };

    fetchStatsData();
  }, []);

  // B) Scroll-Erkennung & synchrone Hochzähl-Animation
  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries) => {
        const [entry] = entries;

        if (entry.isIntersecting && !hasAnimated.current) {
          hasAnimated.current = true;

          const duration = 1500; // Dauer der Animation in ms (1.5 Sekunden)
          const steps = 50; // Anzahl der Zwischenschritte für flüssige Animation
          const stepTime = duration / steps;
          let currentStep = 0;

          const timer = setInterval(() => {
            currentStep++;
            const progress = currentStep / steps;

            // Werte schrittweise berechnen
            setDisplayCount(Math.round(targetCount * progress));
            setDisplayMinutes(Math.round(targetMinutes * progress));

            if (currentStep >= steps) {
              setDisplayCount(targetCount);
              setDisplayMinutes(targetMinutes);
              clearInterval(timer);
            }
          }, stepTime);
        }
      },
      { threshold: 0.3 },
    );

    if (statsRef.current) {
      observer.observe(statsRef.current);
    }

    return () => observer.disconnect();
  }, [targetCount, targetMinutes]);

  // FUNCTIONS
  const openModal = () => {
    setModal(true);
  };

  const closeModal = () => {
    setModal(false);
  };

  const toRegist = () => {
    navigate("/registration");
  };

  return (
    <div className="body-div telecare-content">
      <Navbar />
      {/* SECTION INTRO */}
      <div className="telecare-section" id="telecare-intro">
        <div className="slider-container">
          {slidesData.map((text, index) => (
            <div
              key={index}
              className={`slide ${index === currentSlide ? "active" : ""}`}
            >
              <h3>{text}</h3>
            </div>
          ))}
        </div>
        <div className="intro-div">
          <div className="text-area">
            <h2>
              Telefonbetreuung für Senioren <br />
            </h2>
            <b>
              <ul>
                <li>
                  <FontAwesomeIcon icon={faCheck} /> Unterstützt
                  Eigenständigkeit von Senioren.
                </li>
                <li>
                  <FontAwesomeIcon icon={faCheck} /> Entlastet Angehörige bei
                  der Betreuung.
                </li>
                <li>
                  <FontAwesomeIcon icon={faCheck} /> Keine Hardware. Keine
                  Installation.
                </li>
                <li>
                  <FontAwesomeIcon icon={faCheck} /> Wirkt präventiv. Jeden Tag.
                </li>
              </ul>
            </b>
            {/* MOBILE BILDER-SLIDESHOW (Wird unter 1200px genau hier eingeblendet) */}
            <div className="intro-img-div-mobile">
              <div className="img-container">
                {mobileImages.map((src, index) => (
                  <img
                    key={index}
                    src={src}
                    alt={`Slide ${index + 1}`}
                    className={`intro-img ${
                      index === currentImageIndex ? "active" : ""
                    }`}
                  />
                ))}
              </div>
            </div>
            {/*
                 <p className="intro-text">
              giulianaCare ist die <b>tägliche Telefonbetreuung</b> für
              alleinstehende Seniorinnen und Senioren. Im Gegensatz zum
              Hausnotruf wirkt giulianaCare <b>präventiv</b>. Bis zu drei
              tägliche, freundliche SicherheitsAnrufe. Geht keiner ran oder dein
              Senior äußert Unwohlsein, wirst du sofort kontaktiert.
            </p>
                
                */}

            <div className="intro-button-div">
              <button onClick={toRegist}>
                14 Tage kostenlos testen <FontAwesomeIcon icon={faThumbsUp} />
              </button>
              <button onClick={openModal}>
                Gratis Testanruf <FontAwesomeIcon icon={faPhone} />
              </button>
            </div>
          </div>
          <div className="intro-img-div-desktop">
            <div className="img-container">
              {mobileImages.map((src, index) => (
                <img
                  key={index}
                  src={src}
                  alt={`Slide ${index + 1}`}
                  className={`intro-img ${
                    index === currentImageIndex ? "active" : ""
                  }`}
                />
              ))}
            </div>
          </div>
        </div>
      </div>
      {/** STATISTICS DIV */}
      <div className="quick_statistic_div" ref={statsRef}>
        <h2>
          Bereits <span className="stat-number">{displayCount}</span>{" "}
          Seniorinnen und Senioren und deren Angehörige vertrauen auf die
          Telefonbetreuung von giulianaCARE
          <FontAwesomeIcon icon={faHeart} />
        </h2>
      </div>
      {/*____________________________ */}
      {/*SCENARIO SECTION*/}
      <div className="telecare-section scenario-section" id="scenario-section">
        <div className="scenario-card">
          <div className="scenario-img">
            <img src={getAssetUrl("media/scenario_think.jpg")} />
          </div>
          <p>
            <i>
              "Hat Oma ihre Medikamente genommen? Dank {corpName}{" "}
              Telefonbetreuung weiß ich es. Neben dem Uni-Stress eine Sorge
              weniger!"
            </i>
          </p>
        </div>
        <div className="scenario-card" id="scenario-card-right">
          <p>
            <i>
              "Dank der regelmäßigen Anrufe und Protokollierung weiß ich, wie es
              meinem Vater geht, bevor eventuell etwas passiert."
            </i>
          </p>
          <div className="scenario-img">
            <img src={getAssetUrl("media/scenario_glad.jpg")} />
          </div>
        </div>
        <div className="scenario-card">
          <div className="scenario-img">
            <img src={getAssetUrl("media/scenario_granny.jpg")} />
          </div>
          <p>
            <i>
              "Die {corpName} Telefonbetreuung unterstützt mich bei einem
              eigenständigen Leben in meinem Zuhause, in welchem ich schon seit
              Jahrzehnten lebe!"
            </i>
          </p>
        </div>
      </div>
      {/*_____________________________ */}
      <div className="telecare-section section" id="working">
        <h2>
          So einfach ist der automatische Betreuungsservice von {corpName}{" "}
          Telefonbetreuung
        </h2>
        <div className="working-grid">
          <div className="working-card card">
            <h2>1. Anmelden</h2>
            <p>
              Registriere dich bei {corpName} und wähle bis zu 3 Anrufzeiten
              aus. Diese können jederzeit später geändert werden!
            </p>
          </div>
          <div className="working-card card">
            <h2>2. Tägliche Anrufe</h2>
            <p>
              Die zu betreuende Person erhält täglich bis zu 3 Anrufe, in
              welchem nach dem Wohlbefinden gefragt oder an Wichtiges erinnert
              wird.
            </p>
          </div>
          <div className="working-card card">
            <h2>3. Kontaktiert Angehörige</h2>
            <p>
              Äußert die angerufene Person Unwohlsein oder geht nach mehreren
              Versuchen nicht ans Telefon? Du erhältst sofort eine Nachricht per
              SMS und E-Mail.
            </p>
          </div>
        </div>
        <div className="service-info-div">
          <h2>
            Die {corpName} Telefonbetreuung kann Dich in der <b>präventiven</b>{" "}
            Betreuung unterstützen und Dir zeitnahe Rückmeldungen geben, wenn es
            deinen Liebsten mal nicht gut gehen sollte.
          </h2>
          <div className="table-div">
            <ul className="table-highlight">
              <h2>giulianaCare</h2>
              <li>
                <FontAwesomeIcon icon={faCheck} /> täglich automatisch
              </li>
              <li>
                <FontAwesomeIcon icon={faCheck} /> präventiv
              </li>
              <li>
                <FontAwesomeIcon icon={faCheck} /> jedes Telefon reicht
              </li>
              <li>
                <FontAwesomeIcon icon={faCheck} /> Zusatzfunktionen
              </li>
            </ul>

            <ul>
              <h2>Hausnotruf</h2>
              <li>
                <FontAwesomeIcon icon={faXmark} /> nur per Knopfdruck
              </li>
              <li>
                <FontAwesomeIcon icon={faXmark} /> erst im Notfall
              </li>
              <li>
                <FontAwesomeIcon icon={faXmark} /> Extra-Gerät nötig
              </li>
              <li>
                <FontAwesomeIcon icon={faXmark} /> nur eine Funktion
              </li>
            </ul>
          </div>
          <div className="explain-div">
            <h3>
              Selbstständigkeit für die Liebsten
              <FontAwesomeIcon icon={faHandHoldingHeart} />
            </h3>
            <p>
              Die Kriegs- und Nachkriegsgeneration legt besonders viel Wert auf
              Eigenständigkeit und Unabhängigkeit. Hilfsmittel als Wearables
              oder Zusatzhardware lehnt diese Generation oft ab oder hat
              Schwierigkeiten im Umgang damit. Die Telefonassistenz von{" "}
              {corpName}
              unterstützt ein selbstständiges Leben dort, wo es am schönsten
              ist: <b>Zuhause</b>! Und nutzt das, was bereits vorhanden und
              vertraut ist: das Telefon.
            </p>
            <h3>
              Entlastung für dich <FontAwesomeIcon icon={faHandshakeAngle} />
            </h3>
            <p>
              "Oh nein, ich wollte doch noch nach Oma hören!". "Hat Opa heute
              seine Medikamente genommen?". Diese Fragen gehen im Alltag neben
              Arbeit, Haushalt und Terminen schnell unter. {corpName}{" "}
              Telefonbetreuung unterstützt dich bei der Betreuung von
              Angehörigen und hält dir den Rücken frei.
            </p>
            <h3>
              Wir schützen deine Daten <FontAwesomeIcon icon={faShieldHalved} />
            </h3>
            <p>
              Unsere Server befinden sich ausschließlich in Deutschland und
              unsere Plattform ist DSGVO-konform. Wir verzichten auf Tracking,
              Cookies oder sonstige Weitergabe deiner Daten. Transparenz ist uns
              eine Herzensangelegenheit.
            </p>
            <h3>
              Verantwortungsbewusster Einsatz von KI
              <FontAwesomeIcon icon={faRobot} />
            </h3>
            <p>
              {corpName} setzt sich für den verantwortungsbewussten Einsatz von
              KI ein! Wir vertreten die Meinung, dass KI echte Chancen bietet,
              gewisse Lebensbereiche zu vereinfachen. Daran knüpfen wir mit
              unserem Service an.
            </p>
          </div>
        </div>
        <h2 className="price-heading">Unsere Preise</h2>
        <div className="price-div">
          <div className="price-card card">
            <h2>Sicherheit</h2>
            <div className="price"></div>
            <div className="intervall">
              <p>{price1}€</p>
              <span>
                1 Anruf <br /> pro Tag
              </span>
              <button onClick={toRegist}>Jetzt testen</button>
            </div>
          </div>
          <div className="price-card card">
            <h2>Gut betreut</h2>
            <div className="price"></div>
            <div className="intervall price-highlight">
              <p>{price2}€</p>
              <span>
                2 Anrufe <br /> pro Tag
              </span>
              <button onClick={toRegist}>Jetzt testen</button>
            </div>
          </div>
          <div className="price-card card">
            <h2>Rundum sorglos</h2>
            <div className="price"></div>
            <div className="intervall">
              <p>{price3}€</p>
              <span>
                3 Anrufe <br /> pro Tag
              </span>
              <button onClick={toRegist}>Jetzt testen</button>
            </div>
          </div>
        </div>
        <p className="price-disclaimer">
          *Preise gelten pro Monat, monatlich kündbar
        </p>
      </div>
      <div className="telecare-section" id="QAndA">
        <h2>Häufig gestellte Fragen</h2>
        <details>
          <summary>
            <FontAwesomeIcon icon={faCircleQuestion} />
            Brauche ich extra Hardware oder muss ich Software installieren?
          </summary>
          <p>
            Nein, du brauchst keine extra Hardware und musst keine extra
            Software installieren. Unser Sprachassistent ruft deinen Angehörigen
            direkt auf dem Telefon oder Handy an.
          </p>
        </details>
        <details>
          <summary>
            <FontAwesomeIcon icon={faCircleQuestion} /> Kann ich den
            Sprachassistenten auch pausieren?
          </summary>
          <p>
            Ja, der Sprachassistent lässt sich jederzeit mit nur einem Klick
            deaktivieren und reaktivieren.
          </p>
        </details>
        <details>
          <summary>
            <FontAwesomeIcon icon={faCircleQuestion} />
            Kann ich die Anrufzeiten flexibel ändern?
          </summary>
          <p>Ja, du kannst die Anrufzeiten flexibel anpassen. </p>
        </details>
        <details>
          <summary>
            <FontAwesomeIcon icon={faCircleQuestion} />
            Welche Medikamente und Informationen kann für die Anrufe angeben?
          </summary>
          <p>
            Du kannst jedes Medikament mit Menge oder Stückzahl angeben. Zudem
            kannst du Zusatzinformationen, wie z.B. Erinnerung zur
            Flüssigkeitszufuhr, Terminerinnerungen oder Gedächtnisabfragen
            angeben.
          </p>
        </details>
        <details>
          <summary>
            <FontAwesomeIcon icon={faCircleQuestion} />
            Wie sind die Kündigungsfristen für mein Abo?
          </summary>
          <p>
            Der Vertrag wird auf unbestimmte Zeit geschlossen und kann jederzeit
            mit einer Frist von 14 Tagen zum Monatsende gekündigt werden.
          </p>
        </details>
        <details>
          <summary>
            <FontAwesomeIcon icon={faCircleQuestion} />
            Was passiert mit meinen Daten?
          </summary>
          <p>
            Deine Daten bleiben in Deutschland, dank inländischer
            Server-Standorte. giulianaCARE verzichtet auf Tracking, Cookies und
            die unerlaubte Weitergabe ihrer Daten an Dritte.
          </p>
        </details>
      </div>

      <Footer />

      {modal && (
        <div className="modal-overlay">
          <div className="modal">
            <TestCallForm />
            <button onClick={closeModal} className="modal-button">
              Abbrechen
            </button>
          </div>
        </div>
      )}
    </div>
  );
}

export default TeleCare;
