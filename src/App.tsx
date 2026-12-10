import { useState, useEffect } from "react";
import { useLocation } from "react-router-dom";
import { useRef } from "react";
import { API_BASE } from "./assets/base_url";
import { BrowserRouter as Router, Routes, Route } from "react-router-dom";
import Landingpage from "./routes/landingpage";
import TeleCare from "./routes/telecare";
import Registration from "./routes/registration";
import InstitutionRegistration from "./routes/institution_registration";
import Login from "./routes/login";
import { ProtectedRoute } from "./routes/protectedRoutes";
import Dashboard from "./routes/dashboard";
import InstitutionDashboard from "./routes/institution_dashboard";
import Settings from "./routes/settings";
import SettingsInstitution from "./routes/settings_institution";
import Request from "./routes/request";
import TermsAndConditions from "./routes/termsAndConditions";
import Feedback from "./routes/feedback";
import { Datasecurity } from "./routes/datasecurity";
import { Imprint } from "./routes/imprint";
import { Salespartnership } from "./routes/salespartnership";
import ResetPassword from "./routes/resetPassword";
import Metrics from "./routes/metrics";
import AdminDashboard from "./routes/components/admin_dashboard";
import AdminRegistration from "./routes/admin_registration";
import "./routes/styles/main.scss";
import { ScrollToTop } from "./routes/toTop";
import RepairSite from "./routes/wartung";

// ==========================================
// CAREMATCH KOMPONENTEN
// ==========================================
import CareMatchLanding from "./routes/carematch";
import CarematchRegistration from "./routes/carematch_registration";
import CarematchLogin from "./routes/carematch_login";
import CarematchDashboard from "./routes/carematch_dashboard";

import CarematchOwnProfile from "./routes/carematch_ownprofile";
import CarematchEditProfile from "./routes/carematch_editprofile";

function PageViewTracker() {
  const location = useLocation();
  const lastTrackedPath = useRef<string | null>(null);

  useEffect(() => {
    const currentPath = location.pathname;

    // Nur die beiden öffentlichen Seiten erfassen
    let page: string | null = null;

    if (currentPath === "/" || currentPath === "/telecare") {
      page = "telecare";
    } else if (currentPath === "/main") {
      page = "landing";
    }

    if (!page) return;

    // Doppelte Erfassung desselben Seitenaufrufs verhindern
    if (lastTrackedPath.current === currentPath) return;

    lastTrackedPath.current = currentPath;

    fetch(`${API_BASE}/api/pageViews.php`, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
      },
      body: JSON.stringify({ page }),
      keepalive: true,
    }).catch((error) => {
      console.error("Tracking fehlgeschlagen:", error);
    });
  }, [location.pathname]);

  return null;
}

function App() {
  const [token, setToken] = useState<string | null>(
    localStorage.getItem("token"),
  );
  const [myId, setMyId] = useState<number | null>(
    localStorage.getItem("myId") ? Number(localStorage.getItem("myId")) : null,
  );

  useEffect(() => {
    document.title = "giulianaCARE";
  }, []);

  return (
    <div>
      <Router>
        <ScrollToTop />
        <PageViewTracker />
        <Routes>
          {/* Bestehende öffentliche Routen */}

          <Route path="/" element={<TeleCare />} />
          <Route path="/main" element={<Landingpage />} />
          <Route path="/telecare" element={<TeleCare />} />
          <Route path="/registration" element={<Registration />} />
          <Route
            path="/institution_registration"
            element={<InstitutionRegistration />}
          />
          <Route path="/login" element={<Login />} />
          <Route path="/resetPassword" element={<ResetPassword />} />
          <Route path="/request" element={<Request />} />
          <Route path="/termsAndConditions" element={<TermsAndConditions />} />
          <Route path="/imprint" element={<Imprint />} />
          <Route path="/datasecurity" element={<Datasecurity />} />
          <Route path="/feedback" element={<Feedback />} />
          <Route path="/salespartnership" element={<Salespartnership />} />

          <Route path="/admin_registration" element={<AdminRegistration />} />

          {/* ========================================== */}
          {/* CAREMATCH ROUTEN                            */}
          {/* ========================================== */}

          <Route path="/carematch_login" element={<CarematchLogin />} />
          <Route
            path="/carematch_registration"
            element={<CarematchRegistration />}
          />
          <Route path="/carematch" element={<CareMatchLanding />} />

          <Route
            path="/carematch_dashboard"
            element={
              <ProtectedRoute>
                <CarematchDashboard />
              </ProtectedRoute>
            }
          />

          <Route
            path="/carematch_ownprofile"
            element={
              <ProtectedRoute>
                <CarematchOwnProfile />
              </ProtectedRoute>
            }
          />
          <Route
            path="/carematch_profile/edit"
            element={
              <ProtectedRoute>
                <CarematchEditProfile />
              </ProtectedRoute>
            }
          />

          {/* ========================================== */}
          {/* TELECARE ROUTEN                         */}
          {/* ========================================== */}
          {/* Bestehende geschützte Routen */}
          <Route
            path="/admin_dashboard"
            element={
              <ProtectedRoute>
                <AdminDashboard />
              </ProtectedRoute>
            }
          />
          <Route
            path="/telecare_dashboard"
            element={
              <ProtectedRoute>
                <Dashboard />
              </ProtectedRoute>
            }
          />
          <Route
            path="/institution_dashboard"
            element={
              <ProtectedRoute>
                <InstitutionDashboard />
              </ProtectedRoute>
            }
          />
          <Route
            path="/settings"
            element={
              <ProtectedRoute>
                <Settings />
              </ProtectedRoute>
            }
          />
          <Route
            path="/settings_institution"
            element={
              <ProtectedRoute>
                <SettingsInstitution />
              </ProtectedRoute>
            }
          />
          <Route
            path="/metrics"
            element={
              <ProtectedRoute>
                <Metrics />
              </ProtectedRoute>
            }
          />
        </Routes>
      </Router>
    </div>
  );
}

export default App;
