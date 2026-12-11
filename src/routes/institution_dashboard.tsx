import { useState } from "react";

import { useNavigate, useSearchParams } from "react-router-dom";

import { Link } from "react-router-dom";

import { useEffect } from "react";

import { loadClients, loadCommissions } from "../assets/loader";

import { loadContacts } from "../assets/loader";

import { updateClient, updateContact } from "../assets/updater";

import { toggleStatus } from "../assets/updater";

import { userAge } from "../assets/age";

import { deleteClient } from "../assets/deleter";

import { deleteContact } from "../assets/deleter";
import { deleteCommission, deleteInstitutionMember } from "../assets/deleter";

import { loadUser } from "../assets/loader";

import { loadInstitutionMembers } from "../assets/loader";

import { loadProtocol } from "../assets/loader";


//import { checkCallTimes } from "../assets/call_api";

import SubNavbarInsttution from "./components/navbar_sub_institution";

import Footer from "./components/footer";

import "./styles/dashboard.scss";

import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";

import {
  faTrash,
  faSliders,
  faCaretDown,
  faBuilding,
  faPersonCircleExclamation,
  faIdCard,
  faClone,
} from "@fortawesome/free-solid-svg-icons";

import { API_BASE } from "../assets/base_url";

import { corpName } from "../assets/constants";

import SubNavbarInstitution from "./components/navbar_sub_institution";

interface Client {
  status: string;

  id: number;

  title: string;

  lastname: string;

  firstname: string;

  tel1: string;

  tel2: string;

  birthday: string;

  age: number;

  german_level: string;

  language: string;

  address: string;

  medication: string;

  info: string;

  call_1: string;

  call_2: string;

  call_3: string;

  medication_1: string;

  medication_2: string;

  medication_3: string;
}

interface Contact {
  id: number;

  client_id: number;

  lastname: string;

  firstname: string;

  tel1: string;

  tel2: string;

  email: string;
}

interface User {
  price: string;

  company_name: string;
}

interface Protocol {
  id: number;

  client_id: number;

  created_at: string;

  reason: string;

  lastname: string;

  firstname: string;
}

interface InstitutionClient extends Client {
  user_id: number;
  email: string;
  price: string;
  subscription_status: string;
  protocol: Protocol[];
}

interface InstitutionMember {
  id: number;
  member_name: string;
  email?: string;
  phone?: string;
  is_active?: number | boolean;
}

interface Commission {
  id: number;
  institution_member_id: number;
  customer_name: string;
  customer_email: string;
  status?: string;
  commission_amount?: number | string | null;
  registered_at?: string | null;
  member_name?: string;
}

const initialUserState = {
  price: "",
};

const initialClientState = {
  status: "",

  title: "",

  firstname: "",

  lastname: "",

  tel1: "",

  tel2: "",

  birthday: "",

  language: "",

  german_level: "native",

  address: "",

  info: "",

  call_1: "",

  call_2: "",

  call_3: "",

  medication_1: "",

  medication_2: "",

  medication_3: "",
};

const initialContactState = {
  firstname: "",

  lastname: "",

  tel1: "",

  email: "",
};

const initialCommissionState = {
  firstname: "",

  lastname: "",

  tel1: "",

  email: "",
};

const initialInstitutionMemberState = {
  firstname: "",

  lastname: "",

  tel1: "",

  email: "",
};

const formatTime = (totalMinutes: number | undefined) => {
  if (totalMinutes === undefined || totalMinutes === null) return "--:--";

  const hours = Math.floor(totalMinutes / 60);

  const minutes = totalMinutes % 60;

  return `${hours.toString().padStart(2, "0")}:${minutes.toString().padStart(2, "0")} Uhr`;
};

export default function InstitutionDashboard() {
  //STATES

  const [welcomeModal, setWelcomeModal] = useState(false);

  const [clientModal, setClientModal] = useState(false);

  const [contactModal, setContactModal] = useState(false);
  const [commissionModal, setCommissionModal] = useState(false);
  const [institutionMemberModal, setInstitutionMemberModal] = useState(false);
  const [commissions, setCommissions] = useState<Commission[]>([]);
  const [institutionMembers, setInstitutionMembers] = useState<
    InstitutionMember[]
  >([]);
  const [selectedCommissionMemberId, setSelectedCommissionMemberId] =
    useState<string>("all");

  const [message, setMessage] = useState("");

  const [loading, setLoading] = useState(false);

  const [clients, setClients] = useState<Client[]>([]);

  const [contacts, setContacts] = useState<Contact[]>([]);

  const [formDataClients, setFormDataClients] = useState(initialClientState);

  const [formDataContacts, setFormDataContacts] = useState(initialContactState);

  const [formDataCommissions, setFormDataCommissions] = useState(
    initialCommissionState,
  );

  const [formDataInstitutionMembers, setFormDataInstitutionMembers] = useState(
    initialInstitutionMemberState,
  );

  const [selectedClientId, setSelectedClientId] = useState<number | null>(null);

  const [isEditMode, setIsEditMode] = useState(false);

  const [currentEditId, setCurrentEditId] = useState<number | null>(null);

  const [user, setUser] = useState<User | null>(null); // for call display

  const [protocols, setProtocols] = useState<Protocol[]>([]);

  // SEARCH PARAMS FÜR BEGRÜSSUNGS-CHECK

  const [searchParams, setSearchParams] = useSearchParams();

  //DEFAULTCONTACT

  const [defaultContactModal, setDefaultContactModal] = useState(false);

  const [defaultContact, setDefaultContact] = useState(initialContactState);

  const [hasDefaultContact, setHasDefaultContact] = useState(false);

  const [useDefaultContactForAll, setUseDefaultContactForAll] = useState(false);

  const [askDefaultContactModal, setAskDefaultContactModal] = useState(false);

  const [pendingClientId, setPendingClientId] = useState<number | null>(null);

  const [institutionClients, setInstitutionClients] = useState<InstitutionClient[]>([]);
  const [institutionClientsLoading, setInstitutionClientsLoading] = useState(false);

  const [registrationCode, setRegistrationCode] = useState("");

  //Price formation for frontend

  // Preisschema mit explizitem Typ definieren

  const packageNames: Record<string, string> = {
    gutBetreut: "Gut betreut",

    sicherheit: "Sicherheit",

    rundumSorglos: "Rundum sorglos",
  };

  // Country Codes

  const COUNTRY_CODES = [
    { code: "+49", label: "🇩🇪 Deutschland (+49)" },

    { code: "+43", label: "🇦🇹 Österreich (+43)" },

    { code: "+41", label: "🇨🇭 Schweiz (+41)" },
  ];

  // States für die Vorwahl-Selects in den Modals

  const [countryTel1, setCountryTel1] = useState("");

  const [countryTel2, setCountryTel2] = useState("");

  const [countryContactTel, setCountryContactTel] = useState("");

  //\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_

  //\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_\_

  //=====================

  // CHECK FOR WELCOME MODAL

  //=====================

  useEffect(() => {
    // Prüft, ob ?welcome=true in der URL steht

    if (searchParams.get("welcome") === "true") {
      setWelcomeModal(true);

      // Parameter aus der URL entfernen, damit das Modal bei einem Page-Reload nicht erneut aufploppt

      searchParams.delete("welcome");

      setSearchParams(searchParams, { replace: true });
    }
  }, [searchParams, setSearchParams]);

  //CLOSE WELCOME MODAL

  const closeWelcomeModal = () => {
    setWelcomeModal(false);
  };

  //=====================

  //GET LISTS

  //=====================

  //GET USER DATA

  useEffect(() => {
    // Beim Laden des Dashboards User-Daten abrufen

    loadUserHandler();

    loadInstitutionClientsHandler();
    loadCommissionsHandler();
    loadInstitutionMembersHandler();

    // Falls du Clients und Kontakte auch hier lädst:

    // loadClients(setLoading);

    // loadContacts(setLoading);
  }, []);

  //Automatisches Neuladen beim Tab-Fokus (wenn in der DB etwas geändert wurde)

  useEffect(() => {
    const handleFocus = () => {
      loadUserHandler();

      loadInstitutionClientsHandler();
      loadCommissionsHandler();
      loadInstitutionMembersHandler();

      loadClients(setLoading).then((res) => {
        if (res && res.success) setClients(res.data);
      });

      loadContacts(setLoading).then((res) => {
        if (res && res.success) setContacts(res.data);
      });

      loadProtocol(setLoading).then((res) => {
        if (res && res.success) setProtocols(res.data);
      });
    };

    window.addEventListener("focus", handleFocus);

    return () => window.removeEventListener("focus", handleFocus);
  }, []);

  //GET CLIENTS LIST

  useEffect(() => {
    const getClientData = async () => {
      const result = await loadClients(setLoading);

      if (result && result.success) {
        setClients(result.data);
      }
    };

    getClientData();
  }, []);

  //GET CONTACT LIST

  useEffect(() => {
    const getContactData = async () => {
      const result = await loadContacts(setLoading);

      if (result && result.success) {
        setContacts(result.data);
      }
    };

    getContactData();
  }, []);

  // GET PROTOCOL LIST

  useEffect(() => {
    const getProtocolData = async () => {
      const result = await loadProtocol(setLoading);

      if (result && result.success) {
        setProtocols(result.data);
      }
    };

    getProtocolData();
  }, []);

  //=================================================

  // STANDARD-NOTFALLKONTAKT AUS LOCAL STORAGE LADEN

  //=================================================

  useEffect(() => {
    const institutionId = localStorage.getItem("myId") || "default";

    const storageKey = `institution_default_contact\_${institutionId}`;

    const savedContact = localStorage.getItem(storageKey);

    setUseDefaultContactForAll(
      localStorage.getItem(
        `institution_default_contact_always\_${institutionId}`,
      ) === "true",
    );

    if (savedContact) {
      try {
        const parsedContact = JSON.parse(savedContact);

        setDefaultContact(parsedContact);

        setHasDefaultContact(true);
      } catch (error) {
        console.error("Fehler beim Laden des Standardkontakts:", error);
      }
    }
  }, []);

  //==================

  // CALL API OLD (ONLY FRONTEND - TRIGGERS ONLY WHEN DASH OPEN)

  //==================

  /*

  useEffect(() => {

    const timer = setInterval(() => {

      checkCallTimes();

    }, 30000);



    //Cleanup for reload or leaving site

    return () => clearInterval(timer);

  }, []);

  */

  //==================

  //HANDLE MODALS

  //==================

  // CLIENT MODAL ÖFFNEN (für Neu ODER Bearbeiten)

  const openClientModal = (client?: Client) => {
    if (client && client.id) {
      setIsEditMode(true);

      setCurrentEditId(client.id);

      setFormDataClients({ ...client });
    } else {
      setIsEditMode(false);

      setCurrentEditId(null);

      setFormDataClients(initialClientState);
    }

    setClientModal(true);
  };

  // CONTACT MODAL ÖFFNEN (für Neu ODER Bearbeiten)

  const openContactModal = (clientId: number, contact?: Contact) => {
    setSelectedClientId(clientId);

    if (contact && contact.id) {
      setIsEditMode(true);

      setCurrentEditId(contact.id);

      setFormDataContacts({ ...contact });
    } else {
      setIsEditMode(false);

      setCurrentEditId(null);

      setFormDataContacts(initialContactState);
    }

    setContactModal(true);
  };

  //CLOSE MODALS

  const closeModals = () => {
    setClientModal(false);

    setContactModal(false);

    setIsEditMode(false);

    setCurrentEditId(null);
  };

  //DATE FORMAT

  // Hilfsfunktion zur Formatierung in deutsches Datumsformat (DD.MM.YYYY)

  const formatDateGerman = (dateString: string | undefined) => {
    if (!dateString) return "";

    const date = new Date(dateString);

    if (isNaN(date.getTime())) return dateString; // Falls ungültiges Datum

    return date.toLocaleDateString("de-DE", {
      day: "2-digit",

      month: "2-digit",

      year: "numeric",
    });
  };

  //HANDLE CHANGE (FOR FORM)

  // Change-Handler für Client-Formular

  const handleClientChange = (
    e: React.ChangeEvent<
      HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement
    >,
  ) => {
    const { name, value } = e.target;

    setFormDataClients((prev) => ({
      ...prev,

      [name]: value,
    }));
  };

  // Change-Handler für Contact-Formular

  const handleContactChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const { name, value } = e.target;

    setFormDataContacts((prev) => ({
      ...prev,

      [name]: value,
    }));
  };

  //=====================================

  //HANDLE USER (GET/ LOAD DATA)

  //======================================

  //

  const loadUserHandler = async () => {
    const data = await loadUser(setLoading);

    if (data && data.success && data.user) {
      // Setzt das Preisschema des Benutzers

      setUser(data.user);
    }
  };

  //=====================================

  //HANDLE Institution-User Load)

  //======================================

  //

  const loadInstitutionClientsHandler = async () => {
    setInstitutionClientsLoading(true);

    try {
      const token = localStorage.getItem("token");
      if (!token) {
        console.error("Kein Login-Token vorhanden.");
        setInstitutionClients([]);
        return;
      }

      const response = await fetch(
        `${API_BASE}/api/institution_clients_manager.php`,
        {
          method: "GET",
          headers: {
            "Content-Type": "application/json",
            Authorization: `Bearer ${token}`,
          },
        },
      );

      const result = await response.json();

      if (!response.ok || !result.success) {
        throw new Error(result.message || "Einrichtungs-Clients konnten nicht geladen werden.");
      }

      setInstitutionClients(Array.isArray(result.clients) ? result.clients : []);
      setRegistrationCode(result.registration_code || "");
    } catch (error) {
      console.error("Fehler beim Laden der Einrichtungs-Clients:", error);
      setInstitutionClients([]);
    } finally {
      setInstitutionClientsLoading(false);
    }
  };

  //=====================================

  //=====================================
  // COMMISSIONS & INSTITUTION MEMBERS
  //=====================================

  const loadCommissionsHandler = async () => {
    try {
      const result = await loadCommissions(setLoading);
      if (result?.success) {
        const rows = result.data ?? result.commissions ?? [];
        setCommissions(Array.isArray(rows) ? rows : []);
      } else {
        console.error(
          "Provisionen konnten nicht geladen werden:",
          result?.message,
        );
      }
    } catch (error) {
      console.error("Fehler beim Laden der Provisionen:", error);
    }
  };

  const loadInstitutionMembersHandler = async () => {
    try {
      const result = await loadInstitutionMembers(setLoading);
      if (result?.success) {
        const rows = result.data ?? result.members ?? [];
        setInstitutionMembers(
          Array.isArray(rows)
            ? rows.filter(
                (member) =>
                  member.is_active === undefined ||
                  member.is_active === 1 ||
                  member.is_active === true,
              )
            : [],
        );
      } else {
        console.error(
          "Mitarbeiter konnten nicht geladen werden:",
          result?.message,
        );
      }
    } catch (error) {
      console.error("Fehler beim Laden der Mitarbeiter:", error);
    }
  };

  const openCommissionModal = () => {
    setFormDataCommissions(initialCommissionState);
    setCommissionModal(true);
  };

  const closeCommissionModal = () => {
    setCommissionModal(false);
    setFormDataCommissions(initialCommissionState);
  };

  const openInstitutionMemberModal = () => {
    setFormDataInstitutionMembers(initialInstitutionMemberState);
    setInstitutionMemberModal(true);
  };

  const closeInstitutionMemberModal = () => {
    setInstitutionMemberModal(false);
    setFormDataInstitutionMembers(initialInstitutionMemberState);
  };

  const handleCommissionChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const { name, value } = e.target;
    setFormDataCommissions((prev) => ({ ...prev, [name]: value }));
  };

  const handleInstitutionMemberChange = (
    e: React.ChangeEvent<HTMLInputElement>,
  ) => {
    const { name, value } = e.target;
    setFormDataInstitutionMembers((prev) => ({ ...prev, [name]: value }));
  };

  const handleCommissionSubmit = async (
    e: React.FormEvent<HTMLFormElement>,
  ) => {
    e.preventDefault();
    const token = localStorage.getItem("token");
    const cleanToken = token ? token.replace(/[\r\n]/g, "").trim() : "";
    if (!selectedCommissionMemberId || selectedCommissionMemberId === "all") {
      setMessage("Bitte ordne die Provision einem einzelnen Mitarbeiter zu.");
      return;
    }
    try {
      const response = await fetch(`${API_BASE}/api/commissions_manager.php`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${cleanToken}`,
        },
        body: JSON.stringify({
          customer_name:
            `${formDataCommissions.firstname} ${formDataCommissions.lastname}`.trim(),
          customer_email: formDataCommissions.email,
          institution_member_id: Number(selectedCommissionMemberId),
        }),
      });
      const result = await response.json();
      if (!response.ok || !result.success)
        throw new Error(
          result.message || "Provision konnte nicht angelegt werden.",
        );
      closeCommissionModal();
      await loadCommissionsHandler();
      setMessage("Provision erfolgreich angelegt.");
    } catch (error) {
      console.error("Fehler beim Anlegen der Provision:", error);
      setMessage(
        error instanceof Error
          ? error.message
          : "Fehler beim Anlegen der Provision.",
      );
    }
    setTimeout(() => setMessage(""), 3000);
  };

  const handleInstitutionMemberSubmit = async (
    e: React.FormEvent<HTMLFormElement>,
  ) => {
    e.preventDefault();
    const token = localStorage.getItem("token");
    const cleanToken = token ? token.replace(/[\r\n]/g, "").trim() : "";
    try {
      const response = await fetch(
        `${API_BASE}/api/institution_members_manager.php`,
        {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Authorization: `Bearer ${cleanToken}`,
          },
          body: JSON.stringify({
            member_name:
              `${formDataInstitutionMembers.firstname} ${formDataInstitutionMembers.lastname}`.trim(),
            email: formDataInstitutionMembers.email,
            phone: formDataInstitutionMembers.tel1,
          }),
        },
      );
      const result = await response.json();
      if (!response.ok || !result.success)
        throw new Error(
          result.message || "Mitarbeiter konnte nicht angelegt werden.",
        );
      closeInstitutionMemberModal();
      await loadInstitutionMembersHandler();
      setMessage("Mitarbeiter erfolgreich angelegt.");
    } catch (error) {
      console.error("Fehler beim Anlegen des Mitarbeiters:", error);
      setMessage(
        error instanceof Error
          ? error.message
          : "Fehler beim Anlegen des Mitarbeiters.",
      );
    }
    setTimeout(() => setMessage(""), 3000);
  };

  const handleDeleteInstitutionMember = async (memberId: number) => {
    const member = institutionMembers.find((item) => item.id === memberId);
    if (!member) return;
    if (
      !window.confirm(
        `Mitarbeiter ${member.member_name} und alle zugehörigen Provisionseinträge wirklich löschen?`,
      )
    )
      return;
    try {
      const relatedCommissions = commissions.filter(
        (item) => Number(item.institution_member_id) === memberId,
      );
      for (const commission of relatedCommissions) {
        const commissionResult = await deleteCommission(
          commission.id,
          setLoading,
        );
        if (!commissionResult?.success)
          throw new Error(
            commissionResult?.message ||
              `Provision ${commission.id} konnte nicht gelöscht werden.`,
          );
      }
      const memberResult = await deleteInstitutionMember(memberId, setLoading);
      if (!memberResult?.success)
        throw new Error(
          memberResult?.message || "Mitarbeiter konnte nicht gelöscht werden.",
        );
      setCommissions((prev) =>
        prev.filter((item) => Number(item.institution_member_id) !== memberId),
      );
      setInstitutionMembers((prev) =>
        prev.filter((item) => item.id !== memberId),
      );
      if (selectedCommissionMemberId === String(memberId))
        setSelectedCommissionMemberId("all");
      setMessage(
        "Mitarbeiter und zugehörige Provisionseinträge wurden gelöscht.",
      );
    } catch (error) {
      console.error("Fehler beim Löschen des Mitarbeiters:", error);
      setMessage(
        error instanceof Error
          ? error.message
          : "Fehler beim Löschen des Mitarbeiters.",
      );
      await loadCommissionsHandler();
      await loadInstitutionMembersHandler();
    }
    setTimeout(() => setMessage(""), 3000);
  };

  //HANDLE CLIENTS (ADD & UPDATE)

  //======================================

  const applyDefaultContactToClient = async (clientId: number) => {
    const token = localStorage.getItem("token");

    const cleanToken = token ? token.replace(/[\r\n]/g, "").trim() : "";

    try {
      const response = await fetch(`${API_BASE}/api/contacts_manager.php`, {
        method: "POST",

        headers: {
          "Content-Type": "application/json",

          Authorization: `Bearer ${cleanToken}`,
        },

        body: JSON.stringify({ ...defaultContact, client_id: clientId }),
      });

      const result = await response.json();

      if (result.success) {
        setMessage("Standard-Notfallkontakt erfolgreich übernommen!");

        const updatedContacts = await loadContacts(setLoading);

        if (updatedContacts && updatedContacts.success)
          setContacts(updatedContacts.data);
      } else
        setMessage(
          "Person hinzugefügt, aber Standardkontakt konnte nicht übernommen werden.",
        );
    } catch (error) {
      console.error("Fehler beim Übernehmen des Standardkontakts:", error);

      setMessage(
        "Person hinzugefügt, aber Standardkontakt konnte nicht übernommen werden.",
      );
    }

    setTimeout(() => setMessage(""), 3000);
  };

  const handleDefaultContactChoice = async (useContact: boolean) => {
    const id = pendingClientId;

    setAskDefaultContactModal(false);

    setPendingClientId(null);

    if (useContact && id) await applyDefaultContactToClient(id);
    else {
      setMessage("Person hinzugefügt. Kein Standardkontakt übernommen.");

      setTimeout(() => setMessage(""), 3000);
    }
  };

  const handleClientSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    const token = localStorage.getItem("token");

    const cleanToken = token ? token.replace(/[\r\n]/g, "").trim() : "";

    console.log("LocalStorage 'token' Inhalt:", token);

    console.log("Gesendetes cleanToken:", cleanToken);

    //Convert times for MySQL

    const preparedData = {
      ...formDataClients,

      call_1: formDataClients.call_1 || null,

      call_2: formDataClients.call_2 || null,

      call_3: formDataClients.call_3 || null,
    };

    if (isEditMode && currentEditId) {
      // UPDATE LOGIC

      const result = await updateClient(
        currentEditId,

        preparedData,

        setLoading,
      );

      if (result && result.success) {
        setMessage("Klient erfolgreich aktualisiert!");

        setClientModal(false);

        const updatedData = await loadClients(setLoading);

        if (updatedData && updatedData.success) setClients(updatedData.data);

        setTimeout(() => setMessage(""), 3000);
      } else {
        setMessage("Fehler beim Aktualisieren.");
      }
    } else {
      // ADD LOGIC

      try {
        const response = await fetch(`${API_BASE}/api/clients_manager.php`, {
          method: "POST",

          headers: {
            "Content-Type": "application/json",

            "X-Access-Token": cleanToken,
          },

          body: JSON.stringify(preparedData),
        });

        const result = await response.json();

        if (result.success) {
          setClientModal(false);

          setFormDataClients(initialClientState);

          const updatedData = await loadClients(setLoading);

          if (updatedData && updatedData.success) setClients(updatedData.data);

          const updatedContacts = await loadContacts(setLoading);

          if (updatedContacts && updatedContacts.success)
            setContacts(updatedContacts.data);

          if (result.clientId && hasDefaultContact) {
            if (useDefaultContactForAll)
              await applyDefaultContactToClient(result.clientId);
            else {
              setPendingClientId(result.clientId);

              setAskDefaultContactModal(true);

              setMessage("Person erfolgreich hinzugefügt!");
            }
          } else {
            setMessage("Person erfolgreich hinzugefügt!");

            if (result.clientId) setSelectedClientId(result.clientId);

            setContactModal(true);
          }

          setTimeout(() => setMessage(""), 3000);
        } else {
          setMessage("Hinzufügen fehlgeschlagen!");

          setTimeout(() => setMessage(""), 3000);
        }
      } catch (error) {
        console.error("Netzwerkfehler", error);
      }
    }
  };

  //=====================================

  //HANDLE CONTACTS (ADD & UPDATE)

  //======================================

  const handleContactSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    const token = localStorage.getItem("token");

    const cleanToken = token ? token.replace(/[\r\n]/g, "").trim() : "";

    if (isEditMode && currentEditId) {
      // UPDATE LOGIC

      const result = await updateContact(
        currentEditId,

        formDataContacts,

        setLoading,
      );

      if (result && result.success) {
        setMessage("Kontakt erfolgreich aktualisiert!");

        setContactModal(false);

        const updatedData = await loadContacts(setLoading);

        if (updatedData && updatedData.success) setContacts(updatedData.data);

        setTimeout(() => setMessage(""), 3000);
      } else {
        setMessage("Fehler beim Aktualisieren.");
      }
    } else {
      // ADD LOGIC

      if (!selectedClientId) return;

      const payload = { ...formDataContacts, client_id: selectedClientId };

      try {
        const response = await fetch(`${API_BASE}/api/contacts_manager.php`, {
          method: "POST",

          headers: {
            "Content-Type": "application/json",

            Authorization: `Bearer ${cleanToken}`,
          },

          body: JSON.stringify(payload),
        });

        const result = await response.json();

        if (result.success) {
          setContactModal(false);

          setFormDataContacts(initialContactState);

          setSelectedClientId(null);

          setMessage("Kontakt erfolgreich hinzugefügt!");

          const updatedData = await loadContacts(setLoading);

          if (updatedData && updatedData.success) {
            setContacts(updatedData.data);
          }

          setTimeout(() => setMessage(""), 3000);
        } else {
          setMessage("Hinzufügen fehlgeschlagen!");

          setTimeout(() => setMessage(""), 3000);
        }
      } catch (error) {
        console.error("Netzwerkfehler", error);
      }
    }
  };

  //===================================

  // STANDARD-NOTFALLKONTAKT SPEICHERN

  //===================================

  const handleDefaultContactSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();

    const institutionId = localStorage.getItem("myId") || "default";

    const storageKey = `institution_default_contact\_${institutionId}`;

    localStorage.setItem(storageKey, JSON.stringify(defaultContact));

    localStorage.setItem(
      `institution_default_contact_always\_${institutionId}`,

      String(useDefaultContactForAll),
    );

    setHasDefaultContact(true);

    setDefaultContactModal(false);

    setMessage("Standard-Notfallkontakt erfolgreich gespeichert!");

    setTimeout(() => setMessage(""), 3000);
  };

  // STANDARD-NOTFALLKONTAKT LÖSCHEN

  const deleteDefaultContact = () => {
    const institutionId = localStorage.getItem("myId") || "default";

    const storageKey = `institution_default_contact\_${institutionId}`;

    localStorage.removeItem(storageKey);

    localStorage.removeItem(
      `institution_default_contact_always\_${institutionId}`,
    );

    setUseDefaultContactForAll(false);

    setDefaultContact(initialContactState);

    setHasDefaultContact(false);

    setMessage("Standard-Notfallkontakt entfernt.");

    setTimeout(() => setMessage(""), 3000);
  };

  // DELETE CLIENT

  const handleDeleteClient = async (id: number) => {
    if (!window.confirm("Möchten Sie diesen Eintrag wirklich löschen?")) return;

    const result = await deleteClient(id, setLoading);

    if (result && result.success) {
      setClients((prevClients) =>
        prevClients.filter((client) => client.id !== id),
      );

      setMessage("Eintrag wurde erfolgreich gelöscht.");

      setTimeout(() => setMessage(""), 3000);
    } else {
      setMessage(
        "Fehler beim Löschen: " + (result?.message || "Unbekannter Fehler"),
      );
    }
  };

  //DELETE CONTACT

  const handleDeleteContact = async (id: number) => {
    if (!window.confirm("Kontakt wirklich löschen?")) return;

    const result = await deleteContact(id, setLoading);

    if (result && result.success) {
      setContacts((prev) => prev.filter((c) => c.id !== id));

      setMessage("Kontakt entfernt.");

      setTimeout(() => setMessage(""), 2000);
    } else {
      setMessage("Fehler beim Löschen des Kontakts.");
    }
  };

  //========================================

  // HANDLE STATUS

  //========================================

  // STATUS TOGGLE MIT CONFIRM & OPTIMISTISCHEM UPDATE

  const handleToggleStatus = async (id: number, currentStatus: string) => {
    // Dynamische Frage basierend auf dem aktuellen Status definieren

    const confirmMessage =
      currentStatus === "active"
        ? "Anrufassistent deaktivieren?"
        : "Anrufassistent aktivieren?";

    // Bestätigungs-Dialog anzeigen

    const isConfirmed = window.confirm(confirmMessage);

    // Abbrechen, falls der Benutzer "Abbrechen" klickt

    if (!isConfirmed) return;

    const newStatus = currentStatus === "active" ? "inactive" : "active";

    // 1. UI sofort aktualisieren (für nahtlose Reaktion ohne Reload)

    setClients((prevClients) =>
      prevClients.map((client) =>
        client.id === id ? { ...client, status: newStatus } : client,
      ),
    );

    // 2. Im Hintergrund an das Backend senden

    const result = await toggleStatus(id, newStatus);

    // 3. Bei Fehler: Änderung wieder rückgängig machen

    if (!result || !result.success) {
      setClients((prevClients) =>
        prevClients.map((client) =>
          client.id === id ? { ...client, status: currentStatus } : client,
        ),
      );

      setMessage("Fehler beim Ändern des Status.");

      setTimeout(() => setMessage(""), 3000);
    }
  };

  //Handle County Codes (for client/contact-Form)

  // Handler für Klient Tel 1

  const handleCountryChangeTel1 = (e: React.ChangeEvent<HTMLSelectElement>) => {
    const newCode = e.target.value;

    setCountryTel1(newCode);

    const currentDigits = (formDataClients.tel1 || "").replace(/^\+\d+\s*/, "");

    setFormDataClients((prev) => ({
      ...prev,

      tel1: `${newCode} ${currentDigits}`,
    }));
  };

  // Handler für Klient Tel 2

  const handleCountryChangeTel2 = (e: React.ChangeEvent<HTMLSelectElement>) => {
    const newCode = e.target.value;

    setCountryTel2(newCode);

    const currentDigits = (formDataClients.tel2 || "").replace(/^\+\d+\s*/, "");

    setFormDataClients((prev) => ({
      ...prev,

      tel2: `${newCode} ${currentDigits}`,
    }));
  };

  // Handler für Kontakt Tel

  const handleCountryChangeContactTel = (
    e: React.ChangeEvent<HTMLSelectElement>,
  ) => {
    const newCode = e.target.value;

    setCountryContactTel(newCode);

    const currentDigits = (formDataContacts.tel1 || "").replace(
      /^\+\d+\s*/,

      "",
    );

    setFormDataContacts((prev) => ({
      ...prev,

      tel1: `${newCode} ${currentDigits}`,
    }));
  };

  return (
    <div
      className="body-div institution-dashboard-div"
      id="institution-dashboard-div"
    >
      <SubNavbarInstitution />

      {welcomeModal && (
        <div className="modal-overlay">
          <div className="modal welcome-modal">
            <h2>Herzlich willkommen bei {corpName}!</h2>

            <p>
              Du kannst nun den Telefonassistenten für dein(e) Angehörige(n)
              einrichten und die Notfallkontakte angeben.
            </p>

            <details>
              <summary>
                Tipps beim Einrichten <FontAwesomeIcon icon={faCaretDown} />
              </summary>

              <ul>
                <li>
                  <h3>Zusatzinformationen & Abfragen</h3>
                  Formuliere möglichst präzise, was der Sprachassistent abfragen
                  soll und welche Abfragen getätigt werden sollen. Achte darauf,
                  dass es verständlich für die zu betreuende Person bleibt.
                  Verwende für sie/ihn gewohnte Begriffe.
                </li>

                <li>
                  <h3>Angabe von Telefonnummern</h3>
                  Gib bei allen Telefonnummern den Ländercode an (Beispiel +49
                  177 ...).
                </li>
              </ul>
            </details>

            <button onClick={closeWelcomeModal}>Verstanden</button>
          </div>
        </div>
      )}

      {message && <div className="message-div">{message}</div>}

      <div className="dash-section" id="institution-dash-section">
        <div className="institution-action-buttons">
          <div className="default-info-div">
            <span>
              <strong>
                <FontAwesomeIcon icon={faBuilding} /> Angemeldet als:
              </strong>
            </span>

            {registrationCode && (
              <div className="institution-registration-code">
                <strong>
                  <FontAwesomeIcon icon={faIdCard} /> Dein Einrichtungscode:
                </strong>

                {registrationCode}

                <button
                  type="button"
                  className="copy-button"
                  onClick={() => {
                    navigator.clipboard.writeText(registrationCode);

                    setMessage("Einrichtungscode kopiert!");

                    setTimeout(() => setMessage(""), 3000);
                  }}
                >
                  <FontAwesomeIcon icon={faClone} />
                </button>
              </div>
            )}

            {hasDefaultContact && (
              <div className="default-contact-div">
                <span>
                  <strong>
                    <FontAwesomeIcon icon={faPersonCircleExclamation} />{" "}
                    Standard-Notfallkontakt aktiv:
                  </strong>{" "}
                  {defaultContact.firstname} {defaultContact.lastname}
                </span>

                <button
                  type="button"
                  id="addDefaultContact"
                  onClick={() => setDefaultContactModal(true)}
                >
                  {hasDefaultContact ? "Bearbeiten" : "Hinzufügen"}
                </button>
              </div>
            )}
          </div>

          <div className="action-button-div"></div>
        </div>

        <div className="institution-client-section section-sub-div">
          <h2>Registrierte Kunden</h2>
          <p>Kundenprofile der Nutzer, die sich mit deinem Einrichtungscode registriert haben.</p>

          {institutionClientsLoading ? (
            <p>Kunden werden geladen...</p>
          ) : institutionClients.length > 0 ? (
            <div className="institution-client-list">
              {institutionClients.map((institutionClient) => (
                <details
                  key={institutionClient.id}
                  className="institution-client-card"
                >
                  <summary>
                    <div className="institution-client-summary">
                      <strong>
                        {institutionClient.lastname}, {institutionClient.firstname}
                      </strong>
                      <span>{userAge(institutionClient.birthday)} Jahre</span>
                      <span>
                        {packageNames[institutionClient.price] ||
                          institutionClient.price ||
                          "Paket nicht angegeben"}
                      </span>
                      <span className={`institution-client-status ${institutionClient.status === "active" ? "is-active" : "is-inactive"}`}>
                        {institutionClient.status === "active" ? "Aktiv" : "Inaktiv"}
                      </span>
                    </div>
                  </summary>

                  <div className="institution-client-details">
                    <h3>Anrufzeiten und Medikation</h3>
                    <div className="institution-client-call-row">
                      <strong>Anruf 1</strong>
                      <span>{institutionClient.call_1 || "Keine Anrufzeit hinterlegt"}</span>
                      <span>{institutionClient.medication_1 || "Keine Medikation hinterlegt"}</span>
                    </div>
                    <div className="institution-client-call-row">
                      <strong>Anruf 2</strong>
                      <span>{institutionClient.call_2 || "Keine Anrufzeit hinterlegt"}</span>
                      <span>{institutionClient.medication_2 || "Keine Medikation hinterlegt"}</span>
                    </div>
                    <div className="institution-client-call-row">
                      <strong>Anruf 3</strong>
                      <span>{institutionClient.call_3 || "Keine Anrufzeit hinterlegt"}</span>
                      <span>{institutionClient.medication_3 || "Keine Medikation hinterlegt"}</span>
                    </div>

                    <h3>Anrufprotokoll</h3>
                    {institutionClient.protocol?.length ? (
                      <div className="institution-client-protocol">
                        {institutionClient.protocol.map((entry) => (
                          <div className="institution-client-protocol-entry" key={entry.id}>
                            <strong>
                              {new Date(entry.created_at).toLocaleString("de-DE")}
                            </strong>
                            <p>{entry.reason}</p>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <p>Für diesen Kunden liegen noch keine Protokolleinträge vor.</p>
                    )}
                  </div>
                </details>
              ))}
            </div>
          ) : (
            <p>
              Es wurden noch keine Kundenprofile für registrierte Einrichtungsteilnehmer angelegt.
            </p>
          )}
        </div>

        <div className="institution-commissions-section section-sub-div">
          <h2>Provisionsübersicht</h2>
          <div className="institution-commission-controls">
            <label className="member-label">
              Mitarbeiter auswählen:
              <select
                value={selectedCommissionMemberId}
                onChange={(e) => setSelectedCommissionMemberId(e.target.value)}
              >
                <option value="all">Alle Mitarbeiter</option>
                {institutionMembers.map((member) => (
                  <option key={member.id} value={String(member.id)}>
                    {member.member_name}
                  </option>
                ))}
              </select>
            </label>
            {selectedCommissionMemberId !== "all" && (
              <button
                type="button"
                className="icon-button"
                title="Ausgewählten Mitarbeiter und Provisionen löschen"
                aria-label="Ausgewählten Mitarbeiter löschen"
                onClick={() =>
                  handleDeleteInstitutionMember(
                    Number(selectedCommissionMemberId),
                  )
                }
              >
                <FontAwesomeIcon icon={faTrash} />
              </button>
            )}
            <button
              type="button"
              className="comm-button"
              onClick={openInstitutionMemberModal}
            >
              Mitarbeiter hinzufügen
            </button>
            <button
              type="button"
              className="comm-button"
              onClick={openCommissionModal}
              disabled={institutionMembers.length === 0}
            >
              Provision hinzufügen
            </button>
          </div>
          <div className="institution-commission-list">
            {commissions
              .filter(
                (commission) =>
                  selectedCommissionMemberId === "all" ||
                  Number(commission.institution_member_id) ===
                    Number(selectedCommissionMemberId),
              )
              .map((commission) => (
                <div
                  className="institution-commission-card"
                  key={commission.id}
                >
                  <div>
                    <strong>{commission.customer_name}</strong>
                    <p>{commission.customer_email}</p>
                    {commission.member_name && (
                      <p>Mitarbeiter: {commission.member_name}</p>
                    )}
                  </div>
                  <div>
                    <p>Status: {commission.status || "Offen"}</p>
                    {commission.commission_amount !== null &&
                      commission.commission_amount !== undefined && (
                        <p>Provision: {commission.commission_amount} €</p>
                      )}
                  </div>
                </div>
              ))}
            {commissions.filter(
              (commission) =>
                selectedCommissionMemberId === "all" ||
                Number(commission.institution_member_id) ===
                  Number(selectedCommissionMemberId),
            ).length === 0 && (
              <p>Für diese Auswahl sind noch keine Provisionen vorhanden.</p>
            )}
          </div>
        </div>

        <div className="client-div section-sub-div">
          {loading ? (
            <div className="spinner">Daten werden geladen... </div>
          ) : (
            <div className="client-list">
              {clients.length > 0 ? (
                clients.map((client) => (
                  <div key={client.id} className="client-card">
                    <div className="card-sub client-area">
                      {/*

                      /////////////////////////////////////////////////////////////////

                      CLIENT CARD HEADING&#x20;

                      ////////////////////////////////////////////////////////////////*/}

                      <div
                        className="client-heading "
                        id="mobile-client-heading"
                      >
                        <h2>
                          {client.title} {client.firstname} {client.lastname}{" "}
                          {/*

                          /////////TOGGLE SWITCH STATUS //////////////

                          */}
                          <button
                            type="button"
                            className={`status-toggle ${
                              client.status === "active"
                                ? "is-active"
                                : "is-inactive"
                            }`}
                            onClick={() =>
                              handleToggleStatus(client.id, client.status)
                            }
                            title="Klicken zum Umschalten"
                          >
                            <span className="toggle-slider"></span>

                            <span className="toggle-text">
                              {client.status === "active" ? "aktiv" : "inaktiv"}
                            </span>
                          </button>
                        </h2>

                        <div className="button-div">
                          <button
                            className="icon-button"
                            onClick={() => openClientModal(client)}
                          >
                            <FontAwesomeIcon icon={faSliders} />
                          </button>

                          <button
                            className="icon-button"
                            onClick={() => handleDeleteClient(client.id)}
                            aria-label={`${client.firstname} ${client.lastname} löschen`}
                          >
                            <FontAwesomeIcon icon={faTrash} />
                          </button>
                        </div>
                      </div>

                      <details>
                        <summary>Profil anzeigen</summary>

                        <h3 id="data-grid-heading">Personendaten</h3>

                        {/*

                      /////////////////////////////////////////////////////////////////

                      CLIENT INFORMATION

                      ////////////////////////////////////////////////////////////////*/}

                        <div className="client-grid">
                          <p>
                            <b>Telefonnummer 1:</b> {client.tel1}
                          </p>

                          <p>
                            <b>Telefonnummer 2:</b> {client.tel2}
                          </p>

                          <p>
                            <b>Geburtsdatum:</b>{" "}
                            {formatDateGerman(client.birthday)} (
                            {userAge(client.birthday)} Jahre)
                          </p>

                          <p>
                            <b>Adresse:</b> {client.address}
                          </p>
                        </div>

                        {/*

                      /////////////////////////////////////////////////////////////////

                      CLIENT INFORMATION

                      ////////////////////////////////////////////////////////////////*/}

                        <div className="client-calls">
                          <h3>Anruf(e)</h3>

                          <div className="calls">
                            <div className="calls-item">
                              <p>
                                <b>Anruf 1:</b> {client.call_1} Uhr
                              </p>

                              <p>
                                <b>Medikation/ Info:</b> {client.medication_1}
                              </p>
                            </div>

                            {/* ================= ANRUF 2 (Sichtbar bei "gutBetreut" und "rundumSorglos") ================= */}

                            {(user?.price === "gutBetreut" ||
                              user?.price === "rundumSorglos") && (
                              <div className="calls-item">
                                <p>
                                  <b>Anruf 2:</b> {client.call_2} Uhr
                                </p>

                                <p>
                                  <b>Medikation/ Info:</b> {client.medication_2}
                                </p>
                              </div>
                            )}

                            {/* ================= ANRUF 3 (Nur sichtbar bei "rundumSorglos") ================= */}

                            {user?.price === "rundumSorglos" && (
                              <div className="calls-item">
                                <p>
                                  <b>Anruf 3:</b> {client.call_3} Uhr
                                </p>

                                <p>
                                  <b>Medikation/ Info:</b> {client.medication_3}
                                </p>
                              </div>
                            )}
                          </div>
                        </div>

                        {/*

                      /////////////////////////////////////////////////////////////////

                      CONTACT AREA

                      ////////////////////////////////////////////////////////////////*/}

                        <div className="contact-area">
                          <div className="contact-heading">
                            <h3>
                              Notfallkontakte:{" "}
                              <button
                                onClick={() => openContactModal(client.id)}
                              >
                                Hinzufügen
                              </button>
                            </h3>
                          </div>

                          <div className="contact-list">
                            {/* ABSICHERUNG: (contacts || []) nutzen */}

                            {(contacts || [])

                              .filter(
                                (contact) => contact.client_id === client.id,
                              )

                              .map((contact) => (
                                <div key={contact.id} className="contact-card">
                                  <div className="contact-card-grid">
                                    <div className="card-item">
                                      <h3>Name</h3>

                                      <span>
                                        {contact.lastname}, {contact.firstname}
                                      </span>
                                    </div>

                                    <div className="card-item">
                                      <h3>Mobilnummer</h3>

                                      <span>{contact.tel1}</span>
                                    </div>

                                    <div className="card-item">
                                      <h3>E-Mail</h3>

                                      <span>{contact.email}</span>
                                    </div>
                                  </div>

                                  <div className="button-div">
                                    <button
                                      className="icon-button"
                                      onClick={() =>
                                        openContactModal(client.id, contact)
                                      }
                                    >
                                      <FontAwesomeIcon icon={faSliders} />
                                    </button>

                                    <button
                                      className="icon-button"
                                      onClick={() =>
                                        handleDeleteContact(contact.id)
                                      }
                                    >
                                      <FontAwesomeIcon icon={faTrash} />
                                    </button>
                                  </div>
                                </div>
                              ))}

                            {/* ABSICHERUNG: (contacts || []) nutzen */}

                            {(contacts || []).filter(
                              (c) => c.client_id === client.id,
                            ).length === 0 && (
                              <p>Keine Notfallkontakte hinterlegt.</p>
                            )}
                          </div>
                        </div>

                        {/*==============================

                    PROTOCOL AREA&#x20;

                    =================================

                    */}

                        <div className="protocol-area">
                          <h3>Anruf-Protokoll</h3>

                          <div className="protocol-list">
                            {/* ABSICHERUNG: (protocols || []) nutzen */}

                            {(protocols || [])

                              .filter(
                                (protocol) =>
                                  String(protocol.client_id) ===
                                  String(client.id),
                              )

                              .map((protocol) => (
                                <div
                                  key={protocol.id}
                                  className="protocol-card"
                                >
                                  <p>
                                    <strong>Datum/Uhrzeit:</strong>{" "}
                                    {new Date(
                                      protocol.created_at,
                                    ).toLocaleString("de-DE")}
                                  </p>

                                  <p>
                                    <strong>Grund/Ergebnis:</strong>{" "}
                                    {protocol.reason}
                                  </p>
                                </div>
                              ))}

                            {/* ABSICHERUNG: (protocols || []) nutzen */}

                            {(protocols || []).filter(
                              (protocol) =>
                                String(protocol.client_id) ===
                                String(client.id),
                            ).length === 0 && (
                              <p>Keine Protokolleinträge vorhanden.</p>
                            )}
                          </div>
                        </div>
                      </details>
                    </div>
                  </div>
                ))
              ) : (
                <div className="noListInfo"></div>
              )}
            </div>
          )}
        </div>
      </div>

      {/*===========================

        MODALS

        ==============================*/}

      {defaultContactModal && (
        <div className="modal-overlay">
          <div className="modal">
            <form onSubmit={handleDefaultContactSubmit}>
              <div className="form-div">
                <h3>Standard-Notfallkontakt der Institution</h3>

                <p>
                  Dieser Kontakt kann automatisch oder bei jeder Person einzeln
                  übernommen werden.
                </p>

                <label>
                  Nachname
                  <input
                    type="text"
                    value={defaultContact.lastname}
                    onChange={(e) =>
                      setDefaultContact((prev) => ({
                        ...prev,

                        lastname: e.target.value,
                      }))
                    }
                    required
                  />
                </label>

                <label>
                  Vorname
                  <input
                    type="text"
                    value={defaultContact.firstname}
                    onChange={(e) =>
                      setDefaultContact((prev) => ({
                        ...prev,

                        firstname: e.target.value,
                      }))
                    }
                    required
                  />
                </label>

                <label>
                  Telefonnummer
                  <input
                    type="tel"
                    value={defaultContact.tel1}
                    onChange={(e) =>
                      setDefaultContact((prev) => ({
                        ...prev,

                        tel1: e.target.value,
                      }))
                    }
                    required
                  />
                </label>

                <label>
                  E-Mail-Adresse
                  <input
                    type="email"
                    value={defaultContact.email}
                    onChange={(e) =>
                      setDefaultContact((prev) => ({
                        ...prev,

                        email: e.target.value,
                      }))
                    }
                    required
                  />
                </label>

                <label>
                  <input
                    type="checkbox"
                    checked={useDefaultContactForAll}
                    onChange={(e) =>
                      setUseDefaultContactForAll(e.target.checked)
                    }
                  />{" "}
                  Standard-Notfallkontakt automatisch bei allen neuen Personen
                  verwenden
                </label>
              </div>

              <button type="submit">Standardkontakt speichern</button>

              <button
                type="button"
                onClick={() => setDefaultContactModal(false)}
              >
                Abbrechen
              </button>

              {hasDefaultContact && (
                <button type="button" onClick={deleteDefaultContact}>
                  Standardkontakt löschen
                </button>
              )}
            </form>
          </div>
        </div>
      )}

      {askDefaultContactModal && (
        <div className="modal-overlay">
          <div className="modal">
            <div className="form-div">
              <h3>Standard-Notfallkontakt übernehmen?</h3>

              <p>
                Soll der Standard-Notfallkontakt bei der neu angelegten Person
                hinterlegt werden?
              </p>

              <strong>
                {defaultContact.firstname} {defaultContact.lastname}
              </strong>
            </div>

            <button
              type="button"
              onClick={() => handleDefaultContactChoice(true)}
            >
              Ja, übernehmen
            </button>

            <button
              type="button"
              onClick={() => handleDefaultContactChoice(false)}
            >
              Nein, nicht übernehmen
            </button>
          </div>
        </div>
      )}

      {clientModal && (
        <div className="modal-overlay">
          <div className="modal">
            <form onSubmit={handleClientSubmit}>
              <div className="form-div">
                <h3> {isEditMode ? "Person bearbeiten" : "Neue Person"}</h3>

                <label>
                  Anrede
                  <select
                    name="title"
                    value={formDataClients.title || ""}
                    onChange={handleClientChange}
                    required
                  >
                    <option value="" disabled hidden>
                      Bitte wählen...
                    </option>

                    <option value="Herr">Herr</option>

                    <option value="Frau">Frau</option>

                    <option value="Divers">Divers</option>
                  </select>
                </label>

                <label>
                  Nachname
                  <input
                    type="text"
                    name="lastname"
                    placeholder="Bspw. Müller"
                    value={formDataClients.lastname}
                    onChange={handleClientChange}
                    required
                  />
                </label>

                <label>
                  Vorname
                  <input
                    type="text"
                    name="firstname"
                    placeholder="Bspw. Manfred"
                    value={formDataClients.firstname}
                    onChange={handleClientChange}
                    required
                  />
                </label>

                {/* TELEFONNUMMER 1 */}

                <label>
                  Vorwahl Telefon 1
                  <select
                    value={countryTel1}
                    onChange={handleCountryChangeTel1}
                    required
                  >
                    <option value="" disabled hidden>
                      Vorwahl wählen...
                    </option>

                    {COUNTRY_CODES.map((country) => (
                      <option key={country.code} value={country.code}>
                        {country.label}
                      </option>
                    ))}
                  </select>
                </label>

                <label>
                  Telefonnummer 1
                  <input
                    type="tel"
                    name="tel1"
                    placeholder="Bspw. +49 170 1234567"
                    value={formDataClients.tel1}
                    onChange={handleClientChange}
                    disabled={!countryTel1 && !formDataClients.tel1}
                    required
                  />
                </label>

                {/* TELEFONNUMMER 2 */}

                <label>
                  Vorwahl Telefon 2
                  <select
                    value={countryTel2}
                    onChange={handleCountryChangeTel2}
                  >
                    <option value="" disabled hidden>
                      Vorwahl wählen...
                    </option>

                    {COUNTRY_CODES.map((country) => (
                      <option key={country.code} value={country.code}>
                        {country.label}
                      </option>
                    ))}
                  </select>
                </label>

                <label>
                  Telefonnummer 2
                  <input
                    type="tel"
                    name="tel2"
                    placeholder="Bspw. +49 170 1234567"
                    value={formDataClients.tel2}
                    onChange={handleClientChange}
                    disabled={!countryTel2 && !formDataClients.tel2}
                  />
                </label>

                <label>
                  Geburtsdatum
                  <input
                    type="date"
                    name="birthday"
                    value={formDataClients.birthday}
                    onChange={handleClientChange}
                  />
                </label>

                {/*

                <label>

                  Sprachniveau in Deutsch

                  <select

                    name="german_level"

                    value={formDataClients.german_level}

                    onChange={handleClientChange}

                  >

                    <option value="native">Muttersprache</option>

                    <option value="conversation_good">

                      Kommunikation gut möglich

                    </option>

                    <option value="conversation_bad">

                      Kommunikation schwer möglich

                    </option>

                    <option value="no_german">Spricht kein Deutsch</option>

                  </select>

                </label>

                */}

                {/*

                <label>

                  Bevorzugte Sprache

                  <input

                    name="language"

                    type="text"

                    placeholder="z.B. Russisch, Polnisch, Türkisch..."

                    value={formDataClients.language}

                    onChange={handleClientChange}

                  />

                </label>

                */}

                <label>
                  Adresse (Straße, Hausnummer, Postleitzahl, Ort)
                  <input
                    type="text"
                    name="address"
                    placeholder="Beispielstraße 1, 12345 Musterstadt"
                    value={formDataClients.address}
                    onChange={handleClientChange}
                  />
                </label>

                {/*

                <label>

                  Zusatzinformation

                  <input

                    type="text"

                    name="info"

                    placeholder="z.B. Klient ist Dement..."

                    value={formDataClients.info}

                    onChange={handleClientChange}

                  />

                </label>



                */}

                <h3 id="call-change-heading">Wähle die Anrufzeiten</h3>

                <br />

                <p className="currentPrice">
                  Aktuelles Paket:{" "}
                  <b>
                    {user?.price && packageNames[user.price]
                      ? packageNames[user.price]
                      : user?.price || "Kein Paket gewählt"}
                  </b>
                </p>

                {/* ================= ANRUF 1 (Für alle Tarife sichtbar) ================= */}

                <label htmlFor="call_1">
                  Anruf 1 um:
                  <input
                    type="time"
                    id="call_1"
                    name="call_1"
                    required
                    value={formDataClients.call_1 || ""}
                    onChange={handleClientChange}
                  />
                </label>

                <label htmlFor="medication_1">
                  Medikation / Info Anruf 1:
                  <textarea
                    id="medication_1"
                    name="medication_1"
                    value={formDataClients.medication_1 || ""}
                    onChange={handleClientChange}
                  ></textarea>
                </label>

                {/* ================= ANRUF 2 (Sichtbar bei "gutBetreut" und "rundumSorglos") ================= */}

                {(user?.price === "gutBetreut" ||
                  user?.price === "rundumSorglos") && (
                  <>
                    <label htmlFor="call_2">
                      Anruf 2 um:
                      <input
                        type="time"
                        id="call_2"
                        name="call_2"
                        value={formDataClients.call_2 || ""}
                        onChange={handleClientChange}
                        required
                      />
                    </label>

                    <label htmlFor="medication_2">
                      Medikation / Info Anruf 2:
                      <textarea
                        id="medication_2"
                        name="medication_2"
                        value={formDataClients.medication_2 || ""}
                        onChange={handleClientChange}
                      ></textarea>
                    </label>
                  </>
                )}

                {/* ================= ANRUF 3 (Nur sichtbar bei "rundumSorglos") ================= */}

                {user?.price === "rundumSorglos" && (
                  <>
                    <label htmlFor="call_3">
                      Anruf 3 um:
                      <input
                        type="time"
                        id="call_3"
                        name="call_3"
                        value={formDataClients.call_3 || ""}
                        onChange={handleClientChange}
                        required
                      />
                    </label>

                    <label htmlFor="medication_3">
                      Medikation / Info Anruf 3:
                      <textarea
                        id="medication_3"
                        name="medication_3"
                        value={formDataClients.medication_3 || ""}
                        onChange={handleClientChange}
                      ></textarea>
                    </label>
                  </>
                )}
              </div>

              <button type="submit">Speichern</button>

              <button type="button" onClick={closeModals}>
                Abbrechen
              </button>
            </form>
          </div>
        </div>
      )}

      {contactModal && (
        <div className="modal-overlay">
          <div className="modal">
            <form onSubmit={handleContactSubmit}>
              <div className="form-div">
                <h3>
                  {isEditMode ? "Kontakt bearbeiten" : "Neuer Notfallkontakt"}
                </h3>

                <label>
                  Nachname
                  <input
                    type="text"
                    name="lastname"
                    placeholder="Bspw. Müller"
                    value={formDataContacts.lastname}
                    onChange={handleContactChange}
                  />
                </label>

                <label>
                  Vorname
                  <input
                    type="text"
                    name="firstname"
                    placeholder="Bspw. Manfred"
                    value={formDataContacts.firstname}
                    onChange={handleContactChange}
                  />
                </label>

                <label>
                  Vorwahl Telefon
                  <select
                    value={countryContactTel}
                    onChange={handleCountryChangeContactTel}
                  >
                    <option value="" disabled hidden>
                      Vorwahl wählen...
                    </option>

                    {COUNTRY_CODES.map((country) => (
                      <option key={country.code} value={country.code}>
                        {country.label}
                      </option>
                    ))}
                  </select>
                </label>

                <label>
                  Telefon
                  <input
                    type="tel"
                    name="tel1"
                    placeholder="Bspw. +49 170 1234567"
                    value={formDataContacts.tel1}
                    onChange={handleContactChange}
                    disabled={!countryContactTel && !formDataContacts.tel1}
                  />
                </label>

                <label>
                  E-Mail-Adresse
                  <input
                    type="email"
                    name="email"
                    placeholder="beispiel@muster.de..."
                    value={formDataContacts.email}
                    onChange={handleContactChange}
                    required
                  />
                </label>
              </div>

              <button type="submit">Speichern</button>

              <button type="button" onClick={closeModals}>
                Abbrechen
              </button>
            </form>
          </div>
        </div>
      )}

      {commissionModal && (
        <div className="modal-overlay">
          <div className="modal">
            <form onSubmit={handleCommissionSubmit}>
              <div className="form-div">
                <h3>Neue Provision hinzufügen</h3>
                <label>
                  Vorname des potenziellen Kunden
                  <input
                    type="text"
                    name="firstname"
                    value={formDataCommissions.firstname}
                    onChange={handleCommissionChange}
                    required
                  />
                </label>
                <label>
                  Nachname des potenziellen Kunden
                  <input
                    type="text"
                    name="lastname"
                    value={formDataCommissions.lastname}
                    onChange={handleCommissionChange}
                    required
                  />
                </label>
                <label>
                  E-Mail-Adresse
                  <input
                    type="email"
                    name="email"
                    value={formDataCommissions.email}
                    onChange={handleCommissionChange}
                    required
                  />
                </label>
                <label>
                  Zuständiger Mitarbeiter
                  <select
                    value={
                      selectedCommissionMemberId === "all"
                        ? ""
                        : selectedCommissionMemberId
                    }
                    onChange={(e) =>
                      setSelectedCommissionMemberId(e.target.value)
                    }
                    required
                  >
                    <option value="" disabled>
                      Bitte auswählen...
                    </option>
                    {institutionMembers.map((member) => (
                      <option key={member.id} value={String(member.id)}>
                        {member.member_name}
                      </option>
                    ))}
                  </select>
                </label>
              </div>
              <button type="submit">Provision speichern</button>
              <button type="button" onClick={closeCommissionModal}>
                Abbrechen
              </button>
            </form>
          </div>
        </div>
      )}

      {institutionMemberModal && (
        <div className="modal-overlay">
          <div className="modal">
            <form onSubmit={handleInstitutionMemberSubmit}>
              <div className="form-div">
                <h3>Neuen Mitarbeiter hinzufügen</h3>
                <label>
                  Vorname
                  <input
                    type="text"
                    name="firstname"
                    value={formDataInstitutionMembers.firstname}
                    onChange={handleInstitutionMemberChange}
                    required
                  />
                </label>
                <label>
                  Nachname
                  <input
                    type="text"
                    name="lastname"
                    value={formDataInstitutionMembers.lastname}
                    onChange={handleInstitutionMemberChange}
                    required
                  />
                </label>
                <label>
                  Telefonnummer
                  <input
                    type="tel"
                    name="tel1"
                    value={formDataInstitutionMembers.tel1}
                    onChange={handleInstitutionMemberChange}
                  />
                </label>
                <label>
                  E-Mail-Adresse
                  <input
                    type="email"
                    name="email"
                    value={formDataInstitutionMembers.email}
                    onChange={handleInstitutionMemberChange}
                  />
                </label>
              </div>
              <button type="submit">Mitarbeiter speichern</button>
              <button type="button" onClick={closeInstitutionMemberModal}>
                Abbrechen
              </button>
            </form>
          </div>
        </div>
      )}

      <Footer />
    </div>
  );
}
