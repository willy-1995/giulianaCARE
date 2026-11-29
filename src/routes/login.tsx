import React, { useEffect, useRef, useState } from "react";
import { useNavigate, Link } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCircleCheck } from "@fortawesome/free-solid-svg-icons";
import Navbar from "./components/navbar";
import Footer from "./components/footer";
import "./styles/login.scss";
//BASE URL
import { API_BASE } from "../assets/base_url";

function Login() {
  //STATES
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [message, setMessage] = useState<string | React.JSX.Element>("");

  const [isloading, setIsLoading] = useState(false);
  const [attempts, setAttempts] = useState(0);
  const navigate = useNavigate();
  const redirectTimeoutRef = useRef<number | null>(null);

  // States für "Passwort vergessen"
  const [showForgot, setShowForgot] = useState(false);
  const [forgotEmail, setForgotEmail] = useState("");

  useEffect(() => {
    return () => {
      if (redirectTimeoutRef.current !== null) {
        window.clearTimeout(redirectTimeoutRef.current);
      }
    };
  }, []);

  //FUNCTIONS
  const loginHandler = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (isloading) return;
    setIsLoading(true);

    try {
      const response = await fetch(`${API_BASE}/api/auth/auth.php`, {
        method: "POST",
        body: JSON.stringify({ email, password }),
        headers: { "Content-Type": "application/json" },
      });

      const rawData = await response.text();
      const profileData = JSON.parse(rawData);
      const role = String(profileData.role ?? profileData.user?.role ?? "")
        .trim()
        .toLowerCase();
      console.log("Login-Antwort:", profileData, "Erkannte Rolle:", role);

      const targetRoute =
        role === "institution"
          ? "/institution_dashboard"
          : "/telecare_dashboard";
      console.log("Zielroute:", targetRoute);

      if (profileData.success) {
        setMessage(
          <span id="login-check-message">
            <FontAwesomeIcon icon={faCircleCheck} className="icon" /> Login
            erfolgreich!
          </span>,
        );

        //TOKEN
        if (profileData.token) {
          localStorage.setItem("token", profileData.token);
        }

        const role = profileData.role ?? profileData.user?.role;
        const targetRoute =
          role === "institution"
            ? "/institution_dashboard"
            : "/telecare_dashboard";

        //REDIRECT
        redirectTimeoutRef.current = window.setTimeout(() => {
          navigate(targetRoute);
        }, 3000);
      } else {
        //count attempts
        const newAttempts = attempts + 1;
        setAttempts(newAttempts);

        if (profileData.remaining_attempts === 0) {
          setMessage("Zu viele Fehlversuche. Bitte warte einen Moment.");
        } else {
          setMessage(
            `Login falsch. Noch ${profileData.remaining_attempts ?? "einige"} Versuche.`,
          );
        }

        // Rate-Limit: Bei jedem Fehler 2 Sekunden Sperre,
        // ab 3 Fehlern 30 Sekunden "Abkühlzeit"
        const cooldown = newAttempts >= 3 ? 30000 : 2000;
        setTimeout(() => setIsLoading(false), cooldown);
      }
    } catch (error) {
      console.log(error);
      setMessage("Serverfehler. Bitte versuche es später erneut!");
      setIsLoading(false);
    }
  };

  //Password Reset Handler
  const handleForgotSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsLoading(true);

    try {
      const res = await fetch(
        `${API_BASE}/api/auth/forgot_password.php?action=request`,
        {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ email: forgotEmail }),
        },
      );
      const data = await res.json();
      setMessage(data.message);
    } catch (err) {
      setMessage(
        "Fehler beim Password-Reset. Bitte versuche es später erneut.",
      );
    } finally {
      setIsLoading(false);
    }
  };

  //CLOSE PASSWORD RESET MODAL
  const closePasswordReset = () => {
    setShowForgot(false);
    setMessage("");
  };

  return (
    <div className="body-div login-div">
      <Navbar />
      <div className="distance-div">
        <form id="login-form" onSubmit={loginHandler}>
          <h1>Login</h1>
          <input
            type="email"
            name="email"
            placeholder="E-Mail-Adresse"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            required
          />
          <input
            type="password"
            name="password"
            placeholder="Passwort"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
          />
          <button type="submit" disabled={isloading}>
            {isloading
              ? attempts >= 3
                ? "Gesperrt (30s)"
                : "Prüfe..."
              : "Einloggen"}
          </button>
          <p className="reset-link" onClick={() => setShowForgot(true)}>
            Password zurücksetzen
          </p>
          <Link to={"/telecare"} id="to-landing">
            <span className="link-normal">Zurück</span>
          </Link>
        </form>
        <div className="login-msg-div">{message}</div>
      </div>

      <Footer />
      {showForgot && (
        <div className="modal-overlay">
          <div className="modal">
            <form className="pw-reset-form" onSubmit={handleForgotSubmit}>
              <h2>Passwort zurücksetzen</h2>
              {message}
              <input
                type="email"
                id="pw-forgot-input"
                placeholder="Bitte E-Mail-Adresse eingeben"
                value={forgotEmail}
                onChange={(e) => setForgotEmail(e.target.value)}
                required
              />
              <button type="submit" disabled={isloading}>
                {isloading ? "Sende..." : "Link anfordern"}
              </button>
              <button type="button" onClick={closePasswordReset}>
                Abbrechen
              </button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}

export default Login;
