
    
  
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

import { loadInstitutionUsers } from "../assets/loader";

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

