//BASE URL
import { API_BASE } from "../assets/base_url";

export const loadClients = async (setLoading: (loading: boolean) => void) =>{
    const token = localStorage.getItem("token");
    if (!token) return { success: false, message: "Kein Token vorhanden" };
    setLoading(true);
    try{const response = await fetch(
      `${API_BASE}/api/clients_manager.php`,
      {
        method: "GET",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
        }
      },
    );

    const rawdata = await response.text();
    //console.log("Antwort: ", rawdata);
    const data = JSON.parse(rawdata);

   return data;
     
    } catch (error){
      console.log("Fehler beim Laden der Clients: ", error);
    } finally {
      setLoading(false);
    }
    
    
  };

//GET CONTACTS
  export const loadContacts = async (setLoading: (loading: boolean) => void) =>{
    const token = localStorage.getItem("token");
    if (!token) return { success: false, message: "Kein Token vorhanden" };
    setLoading(true);
    try{const response = await fetch(
      `${API_BASE}/api/contacts_manager.php`,
      {
        method: "GET",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
        }
      },
    );

    const rawdata = await response.text();
    //console.log("Antwort: ", rawdata);
    const data = JSON.parse(rawdata);

   return data;
     
    } catch (error){
      console.log("Fehler beim Laden der Kontakte: ", error);
    } finally {
      setLoading(false);
    }
    
  };

//GET USER DATA
export const loadUser = async (setLoading: (loading: boolean) => void) => {
  const token = localStorage.getItem("token");
  if (!token) return { success: false, message: "Kein Token vorhanden" };
  setLoading(true);
  try {
    const response = await fetch(`${API_BASE}/api/users_manager.php`, {
      method: "GET",
      headers: {
        "Content-Type": "application/json",
        Authorization: `Bearer ${token}`,
      },
    });

    const rawdata = await response.text();
    //console.log("User Antwort: ", rawdata);
    const data = JSON.parse(rawdata);

    return data;
  } catch (error) {
    console.log("Fehler beim Laden des Users: ", error);
  } finally {
    setLoading(false);
  }
};

//GET INCIDENTS PROTOCOL
export const loadProtocol = async (setLoading: (loading: boolean) => void) => {
  const token = localStorage.getItem("token");
  if (!token) return { success: false, message: "Kein Token vorhanden" };
  setLoading(true);
  try {
    const response = await fetch(`${API_BASE}/api/protocol_manager.php`, {
      method: "GET",
      headers: {
        "Content-Type": "application/json",
        Authorization: `Bearer ${token}`,
      },
    });

    const rawdata = await response.text();
    //console.log("Protokoll Antwort: ", rawdata);
    const data = JSON.parse(rawdata);
    //console.log("Protokoll geladen");

    return data;
  } catch (error) {
    console.log("Fehler beim Laden des Protokolls: ", error);
  } finally {
    setLoading(false);
  }
};

//VAPI STATS

export interface VapiCall {
  id: string;
  duration_seconds: number;
  duration_minutes: number;
  cost: number;
  created_at: string;
  status?: string;
  ended_reason?: string;
}

export interface VapiAverage {
  duration_seconds: number;
  duration_minutes: number;
  cost: number;
}

export interface VapiStatsResponse {
  success: boolean;
  totalMinutes: number;
  totalSeconds: number;
  totalCost: number;
  totalCallsCount: number;
  average: VapiAverage;
  calls: VapiCall[];
}

export const loadVapiStats = async (): Promise<VapiStatsResponse> => {
  try {
    const response = await fetch(`${API_BASE}/api/get_vapi_stats.php`);
    const data: VapiStatsResponse = await response.json();
    return data;
  } catch (error) {
    console.error("Fehler beim Laden der Vapi Stats:", error);
    return {
      success: false,
      totalMinutes: 0,
      totalSeconds: 0,
      totalCost: 0,
      totalCallsCount: 0,
      average: { duration_seconds: 0, duration_minutes: 0, cost: 0 },
      calls: [],
    };
  }
};


// PAGE VIEW STATISTICS

export interface PageViewStats {
  success: boolean;
  totalViews: number;
  telecareViews: number;
  landingViews: number;
  averagePerDay: number;
  averagePerMonth: number;
  hourlyStats: {
    hour: number;
    views: number;
  }[];
  weekdayStats: {
    weekday: number;
    views: number;
  }[];
  monthlyStats: {
    month: string;
    views: number;
  }[];
  dailyStats: {
    date: string;
    views: number;
  }[];
}

export interface PageViewFilters {
  page?: "all" | "telecare" | "landing";
  from?: string;
  to?: string;
  groupBy?: "hour" | "weekday" | "day" | "month";
}

export const loadPageViewStats = async (
  filters: PageViewFilters = {},
): Promise<PageViewStats> => {
  const token = localStorage.getItem("token");

  const emptyStats: PageViewStats = {
    success: false,
    totalViews: 0,
    telecareViews: 0,
    landingViews: 0,
    averagePerDay: 0,
    averagePerMonth: 0,
    hourlyStats: [],
    weekdayStats: [],
    monthlyStats: [],
    dailyStats: [],
  };

  if (!token) return emptyStats;

  try {
    const params = new URLSearchParams();

    if (filters.page) params.append("page", filters.page);
    if (filters.from) params.append("from", filters.from);
    if (filters.to) params.append("to", filters.to);
    if (filters.groupBy) params.append("groupBy", filters.groupBy);

    const response = await fetch(
      `${API_BASE}/api/analytics.php?${params.toString()}`,
      {
        method: "GET",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
        },
      },
    );

    const rawData = await response.text();
    const data: PageViewStats = JSON.parse(rawData);

    if (!response.ok || !data.success) {
      console.error("Fehler beim Laden der Seitenaufrufe:", data);
      return emptyStats;
    }

    return data;
  } catch (error) {
    console.error("Fehler beim Laden der Seitenaufrufe:", error);
    return emptyStats;
  }
};



export interface InstitutionUser {
  id: number;
  email: string;
  price: string;
  subscription_status: string;
}

export const loadInstitutionUsers = async () => {
  const token = localStorage.getItem("token");

  if (!token) {
    return { success: false, users: [], message: "Kein Token vorhanden" };
  }

  try {
    const response = await fetch(
      `${API_BASE}/api/users_manager.php?institution_users=1`,
      {
        method: "GET",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
        },
      },
    );

    const data = await response.json();

    if (!response.ok || !data.success) {
      return {
        success: false,
        users: [],
        message: data.message || "Nutzer konnten nicht geladen werden.",
      };
    }

    return data;
  } catch (error) {
    console.error("Fehler beim Laden der Einrichtung-Nutzer:", error);

    return {
      success: false,
      users: [],
      message: "Verbindungsfehler beim Laden der Nutzer.",
    };
  }
};


// GET COMMISSIONS
export const loadCommissions = async (
  setLoading: (loading: boolean) => void
) => {
  const token = localStorage.getItem("token");

  if (!token) {
    return { success: false, message: "Kein Token vorhanden" };
  }

  setLoading(true);

  try {
    const response = await fetch(
      `${API_BASE}/api/commissions_manager.php`,
      {
        method: "GET",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
        },
      }
    );

    const rawData = await response.text();
    const data = JSON.parse(rawData);

    return data;
  } catch (error) {
    console.error("Fehler beim Laden der Vermittlungen:", error);
    return {
      success: false,
      message: "Vermittlungen konnten nicht geladen werden.",
    };
  } finally {
    setLoading(false);
  }
};


// GET INSTITUTION MEMBERS
export const loadInstitutionMembers = async (
  setLoading: (loading: boolean) => void
) => {
  const token = localStorage.getItem("token");

  if (!token) {
    return { success: false, message: "Kein Token vorhanden" };
  }

  setLoading(true);

  try {
    const response = await fetch(
      `${API_BASE}/api/institution_members_manager.php`,
      {
        method: "GET",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
        },
      }
    );

    const rawData = await response.text();
    const data = JSON.parse(rawData);

    return data;
  } catch (error) {
    console.error("Fehler beim Laden der Mitarbeiter:", error);
    return {
      success: false,
      message: "Mitarbeiter konnten nicht geladen werden.",
    };
  } finally {
    setLoading(false);
  }
};
