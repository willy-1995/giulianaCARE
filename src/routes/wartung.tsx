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
import "./styles/repair.scss";
import { loadClients } from "../assets/loader";
import { loadVapiStats } from "../assets/loader";
import { price1, price2, price3, corpName } from "../assets/constants";

function RepairSite() {
  const getAssetUrl = (path: string) => `${import.meta.env.BASE_URL}${path}`;

  return (
    <div className="body-div repair-content">
      <main className="maintenance-container">
        <div className="maintenance-content">
          <img
            src={getAssetUrl("media/giulianaCareCut.png")}
            alt="logo"
            id="logo"
          />

          <h1>Wartungsarbeiten</h1>

          <p>
            giulianaCARE ist schnellstmöglich wieder erreichbar.
            <br />
            Alle aktuellen Anrufe werden weiterhin durchgeführt!
          </p>
          <div className="contact-div">
            <h2>Kontakt</h2>

            <a
              href="https://wa.me/4915170135563"
              target="_blank"
              rel="noopener noreferrer"
            >
              <h3>
                <FontAwesomeIcon icon={faWhatsapp} /> Whatsapp
              </h3>
            </a>
            <Link to={"/request"}>
              <h3>
                <FontAwesomeIcon icon={faEnvelope} /> E-Mail
              </h3>
            </Link>
            {/*
          <Link to={"/salespartnership"}>
            <h3>
              <FontAwesomeIcon icon={faHandshake} /> Vertriebspartner werden
            </h3>
          </Link>
          */}
          </div>
        </div>
      </main>

      <Footer />
    </div>
  );
}

export default RepairSite;
