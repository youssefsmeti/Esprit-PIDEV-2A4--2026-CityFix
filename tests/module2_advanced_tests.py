#!/usr/bin/env python3
"""
CITYFIX — Tests automatisés du Module 2 (fonctionnalités avancées) :
  1. Priorisation et classification des demandes
  2. Attestations numériques PDF avec QR Code et vérification publique
  3. Pièces justificatives et contrôle automatisé / détection d'anomalies

À exécuter sur une base de TEST isolée (jamais sur la base de production).
Usage :
  python tests/module2_advanced_tests.py http://127.0.0.1:8099
"""
import http.cookiejar
import os
import re
import struct
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zlib

BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://localhost/CityFix").rstrip("/")
PROJECT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), ".."))
MAIL_LOG = sys.argv[2] if len(sys.argv) > 2 else os.path.join(PROJECT, "storage", "logs", "mail.log")
RESULTS = []


def check(test_id, label, condition, detail=""):
    RESULTS.append((test_id, label, bool(condition), detail))
    status = "OK " if condition else "ÉCHEC"
    extra = f"  ({detail})" if detail and not condition else ""
    print(f"[{status}] {test_id} — {label}{extra}")


class Client:
    def __init__(self):
        self.cj = http.cookiejar.CookieJar()

        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, req, fp, code, msg, headers, newurl):
                return None

        self.opener_no_redir = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cj), NoRedirect())
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cj))

    def get_bytes(self, action, follow=True, **params):
        q = urllib.parse.urlencode({"action": action, **params})
        u = f"{BASE}/index.php?{q}"
        op = self.opener if follow else self.opener_no_redir
        try:
            r = op.open(u)
            return r.status, dict(r.headers), r.read()
        except urllib.error.HTTPError as e:
            return e.code, dict(e.headers), e.read()

    def get(self, action, follow=True, **params):
        st, h, b = self.get_bytes(action, follow=follow, **params)
        return st, h, b.decode("utf-8", errors="replace")

    def post(self, action, data, follow=True):
        q = urllib.parse.urlencode({"action": action})
        u = f"{BASE}/index.php?{q}"
        body = urllib.parse.urlencode(data).encode("utf-8")
        req = urllib.request.Request(u, data=body, method="POST")
        op = self.opener if follow else self.opener_no_redir
        try:
            r = op.open(req)
            return r.status, dict(r.headers), r.read().decode("utf-8", errors="replace")
        except urllib.error.HTTPError as e:
            return e.code, dict(e.headers), e.read().decode("utf-8", errors="replace")

    def post_multipart(self, action, fields, files, follow=True):
        """files: list of (field_name, filename, content_bytes, content_type)"""
        boundary = "----CityFixBoundary" + uuid.uuid4().hex
        parts = []
        for k, v in fields.items():
            parts.append(
                f"--{boundary}\r\nContent-Disposition: form-data; name=\"{k}\"\r\n\r\n{v}\r\n".encode("utf-8")
            )
        for field_name, filename, content_bytes, ctype in files:
            parts.append(
                f"--{boundary}\r\nContent-Disposition: form-data; name=\"{field_name}\"; filename=\"{filename}\"\r\n"
                f"Content-Type: {ctype}\r\n\r\n".encode("utf-8") + content_bytes + b"\r\n"
            )
        parts.append(f"--{boundary}--\r\n".encode("utf-8"))
        body = b"".join(parts)

        q = urllib.parse.urlencode({"action": action})
        u = f"{BASE}/index.php?{q}"
        req = urllib.request.Request(
            u,
            data=body,
            method="POST",
            headers={"Content-Type": f"multipart/form-data; boundary={boundary}"},
        )
        op = self.opener if follow else self.opener_no_redir
        try:
            r = op.open(req)
            return r.status, dict(r.headers), r.read().decode("utf-8", errors="replace")
        except urllib.error.HTTPError as e:
            return e.code, dict(e.headers), e.read().decode("utf-8", errors="replace")

    def csrf(self, action, **params):
        _, _, html = self.get(action, **params)
        m = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', html)
        return m.group(1) if m else ""


def last_code(email):
    with open(MAIL_LOG, encoding="utf-8") as f:
        entries = f.read().split("\n\n")
    for entry in reversed(entries):
        if f"<{email}>" in entry:
            m = re.search(r"Code de vérification CITYFIX : (\d{6})", entry)
            if m:
                return m.group(1)
    return ""


def login(email, password):
    c = Client()
    t = c.csrf("login")
    st, hdrs, _ = c.post("login", {"csrf_token": t, "email": email, "password": password}, follow=False)
    assert st == 302 and "two_factor" in hdrs.get("Location", ""), f"Login failed for {email}: {st}"
    t2 = c.csrf("two_factor")
    st2, _, _ = c.post("two_factor_verify", {"csrf_token": t2, "code": last_code(email)}, follow=False)
    assert st2 == 302, f"2FA failed for {email}: {st2}"
    return c


def make_minimal_pdf(text_content):
    escaped = text_content.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")
    stream = f"BT /F1 12 Tf 50 700 Td ({escaped}) Tj ET".encode("latin1")
    objs = [
        b"1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
        b"2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
        b"3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>\nendobj\n",
        b"4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        b"5 0 obj\n<< /Length " + str(len(stream)).encode("ascii") + b" >>\nstream\n" + stream + b"\nendstream\nendobj\n",
    ]
    pdf = b"%PDF-1.4\n"
    offsets = [0]
    for o in objs:
        offsets.append(len(pdf))
        pdf += o
    xref = len(pdf)
    pdf += f"xref\n0 {len(objs)+1}\n0000000000 65535 f \n".encode("ascii")
    for off in offsets[1:]:
        pdf += f"{off:010d} 00000 n \n".encode("ascii")
    pdf += f"trailer\n<< /Size {len(objs)+1} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n".encode("ascii")
    return pdf


def make_png(width, height):
    def chunk(ctype, data):
        c = ctype + data
        return struct.pack(">I", len(data)) + c + struct.pack(">I", zlib.crc32(c) & 0xFFFFFFFF)

    ihdr = struct.pack(">IIBBBBB", width, height, 8, 2, 0, 0, 0)
    raw_row = b"\x00" + (b"\x20\x60\xa0" * width)
    idat = zlib.compress(raw_row * height)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", ihdr) + chunk(b"IDAT", idat) + chunk(b"IEND", b"")


def extract_pdf_stream(pdf_bytes):
    m = re.search(rb"stream\r?\n(.*?)\r?\nendstream", pdf_bytes, re.DOTALL)
    if not m:
        return ""
    raw = m.group(1)
    try:
        return zlib.decompress(raw).decode("latin1", errors="replace")
    except Exception:
        return raw.decode("latin1", errors="replace")


def main():
    cit1 = login("citoyen@cityfix.tn", "Citoyen@2026")
    cit2 = login("rania.kefi@exemple.com", "Citoyen@2026")
    agent1 = login("agent@cityfix.tn", "Agent@2026")
    admin = login("admin@cityfix.tn", "Admin@2026")
    anon = Client()

    # Second agent for isolation checks (create if missing)
    t_adm = admin.csrf("user_create")
    admin.post("user_store", {
        "csrf_token": t_adm, "nom": "Ben Ali", "prenom": "Sami",
        "email": "sami.agent@exemple.com", "telephone": "", "role_id": "2",
        "statut": "actif", "password": "Agent2@2026", "password_confirm": "Agent2@2026",
    })
    agent2 = login("sami.agent@exemple.com", "Agent2@2026")

    # Find type_id for "Certificat de résidence" (has 3 required documents)
    _, _, cat_html = anon.get("documents")
    m_type = re.search(r"action=document_type&amp;id=(\d+)[^>]*>[^<]*</a>", cat_html)
    # Specifically pick Certificat de résidence if present
    _, _, req_form = cit1.get("request_create")
    m_cert = re.search(r'<option value="(\d+)"[^>]*>\s*Certificat de résidence', req_form)
    type_cert = m_cert.group(1) if m_cert else (m_type.group(1) if m_type else "1")

    # =========================================================
    # FEATURE 1 : PRIORISATION
    # =========================================================
    t = cit1.csrf("request_create")
    st, hdrs, _ = cit1.post("request_store", {"csrf_token": t, "document_type_id": type_cert, "priority": "urgente"}, follow=False)
    r1 = int(re.search(r"id=(\d+)", hdrs["Location"]).group(1))
    _, _, h_r1 = cit1.get("request_show", id=r1)
    check("F1-01", "Nouvelle demande reçoit automatiquement la priorité Normale (injection ignorée)",
          st == 302 and "Priorité : Normale" in h_r1)

    st_c_prio, _, _ = cit1.post("agent_request_priority", {"csrf_token": cit1.csrf("request_show", id=r1), "id": r1, "priority": "urgente"}, follow=False)
    check("F1-02", "Citoyen refusé pour modifier la priorité (403)", st_c_prio == 403)

    st_a_prio, _, _ = admin.post("agent_request_priority", {"csrf_token": admin.csrf("dashboard"), "id": r1, "priority": "urgente"}, follow=False)
    check("F1-03", "Administrateur refusé pour modifier la priorité (403)", st_a_prio == 403)

    st_unclaimed, _, _ = agent1.post("agent_request_priority", {"csrf_token": agent1.csrf("agent_requests"), "id": r1, "priority": "urgente"}, follow=False)
    check("F1-04", "Demande non prise en charge : modification de priorité impossible (404)", st_unclaimed == 404)

    # Create r2 (faible) and r3 (urgente) in assigned list, plus verify queue urgent-first
    t = cit1.csrf("request_create")
    _, hdr2, _ = cit1.post("request_store", {"csrf_token": t, "document_type_id": type_cert}, follow=False)
    r2 = int(re.search(r"id=(\d+)", hdr2["Location"]).group(1))

    agent1.post("agent_request_claim", {"csrf_token": agent1.csrf("agent_requests"), "id": r1})
    agent1.post("agent_request_claim", {"csrf_token": agent1.csrf("agent_requests"), "id": r2})

    _, _, h_prio = agent1.post("agent_request_priority", {"csrf_token": agent1.csrf("agent_request_show", id=r1), "id": r1, "priority": "urgente"})
    check("F1-05", "Agent responsable modifie la priorité sans changer le statut",
          "Priorité : Urgente" in h_prio and "En cours" in h_prio)

    agent1.post("agent_request_priority", {"csrf_token": agent1.csrf("agent_request_show", id=r2), "id": r2, "priority": "faible"})
    _, _, ag_list = agent1.get("agent_requests")
    check("F1-06", "Les demandes urgentes apparaissent avant les demandes faibles dans la liste",
          0 < ag_list.find(f"#{r1}<") < ag_list.find(f"#{r2}<"))

    st_ag2, _, _ = agent2.post("agent_request_priority", {"csrf_token": agent2.csrf("agent_requests"), "id": r1, "priority": "faible"}, follow=False)
    check("F1-07", "Autre agent refusé sur la modification de priorité (404)", st_ag2 == 404)

    st_get_prio, _, _ = agent1.get("agent_request_priority", follow=False)
    check("F1-08", "GET sur agent_request_priority refusé (405)", st_get_prio == 405)

    # =========================================================
    # FEATURE 2 : ATTESTATIONS PDF & QR CODE
    # =========================================================
    m_ref = re.search(r"(CF-\d{4}-[A-F0-9]{12})", h_r1)
    ref1 = m_ref.group(1) if m_ref else ""
    check("F2-01", "Référence unique non prévisible générée et affichée après dépôt", bool(ref1))
    check("F2-02", "QR Code SVG affiché dans l'espace citoyen", "<svg" in h_r1 and "attestation_verify" in h_r1)

    st_pdf, hdr_pdf, pdf_bytes = cit1.get_bytes("attestation_download", id=r1, mode="download")
    stream_txt = extract_pdf_stream(pdf_bytes)
    check("F2-03", "Téléchargement PDF citoyen valide (%PDF-1.4, contenu complet)",
          st_pdf == 200 and hdr_pdf.get("Content-Type") == "application/pdf"
          and pdf_bytes.startswith(b"%PDF-1.4") and b"%%EOF" in pdf_bytes
          and ref1 in stream_txt and "Amine Trabelsi" in stream_txt and "Certificat de r" in stream_txt)

    st_other_dl, _, _ = cit2.get_bytes("attestation_download", follow=False, id=r1)
    check("F2-04", "Autre citoyen ne peut pas télécharger l'attestation (404)", st_other_dl == 404)

    st_ag_dl, _, _ = agent1.get_bytes("attestation_download", follow=False, id=r1)
    check("F2-05", "Agent bloqué sur la route de téléchargement citoyen (403)", st_ag_dl == 403)

    m_verify = re.search(r'href="([^"]*action=attestation_verify[^"]*)"', h_r1)
    verify_qs = urllib.parse.parse_qs(urllib.parse.urlparse(m_verify.group(1).replace("&amp;", "&")).query) if m_verify else {}
    v_ref = verify_qs.get("ref", [""])[0]
    v_tok = verify_qs.get("token", [""])[0]
    st_v, _, v_html = anon.get("attestation_verify", ref=v_ref, token=v_tok)
    check("F2-06", "Page publique QR Code confirme l'authenticité sans exposer de données personnelles",
          st_v == 200 and "Attestation authentique" in v_html and ref1 in v_html
          and "Amine" not in v_html and "Trabelsi" not in v_html and "citoyen@cityfix.tn" not in v_html)

    bad_tok = ("0" if v_tok[0] != "0" else "1") + v_tok[1:] if v_tok else "0" * 64
    _, _, bad_v_html = anon.get("attestation_verify", ref=ref1, token=bad_tok)
    check("F2-07", "Jeton QR Code altéré refusé sur la page publique", "Vérification échouée" in bad_v_html)

    # =========================================================
    # FEATURE 3 : PIÈCES JUSTIFICATIVES & CONTRÔLE AUTOMATISÉ
    # =========================================================
    t_f3 = cit1.csrf("request_create")
    _, hdr_f3, _ = cit1.post("request_store", {"csrf_token": t_f3, "document_type_id": type_cert}, follow=False)
    r_f3 = int(re.search(r"id=(\d+)", hdr_f3["Location"]).group(1))
    _, _, h_f3 = cit1.get("request_show", id=r_f3)
    check("F3-01", "Détection automatique des pièces obligatoires manquantes",
          ("Aucune pièce déposée" in h_f3 or "Pièces obligatoires manquantes" in h_f3) and "Manquante" in h_f3)

    # 3a. Refus MIME / extension dangereuse (.php renommé en .pdf, .exe, fichier vide)
    t_up = cit1.csrf("request_show", id=r_f3)
    _, _, err_mime = cit1.post_multipart(
        "request_attachment_store",
        {"csrf_token": t_up, "id": str(r_f3), "requirement_label": "Carte d'identité nationale"},
        [("attachment", "faux.pdf", b"<?php echo 'hack'; ?>", "application/pdf")],
    )
    check("F3-02", "Fichier PHP déguisé en PDF refusé (contrôle MIME réel côté serveur)",
          "Incohérence de format" in err_mime or "Signature PDF invalide" in err_mime)

    _, _, err_ext = cit1.post_multipart(
        "request_attachment_store",
        {"csrf_token": cit1.csrf("request_show", id=r_f3), "id": str(r_f3), "requirement_label": "Carte d'identité nationale"},
        [("attachment", "script.exe", b"MZ\x90\x00test", "application/octet-stream")],
    )
    check("F3-03", "Extension .exe refusée avec message explicite", "Format non autorisé" in err_ext)

    _, _, err_empty = cit1.post_multipart(
        "request_attachment_store",
        {"csrf_token": cit1.csrf("request_show", id=r_f3), "id": str(r_f3), "requirement_label": "Carte d'identité nationale"},
        [("attachment", "vide.pdf", b"", "application/pdf")],
    )
    check("F3-04", "Fichier vide (0 octet) refusé", "est vide" in err_empty)

    # 3b. Dépôt d'un PDF conforme techniquement pour CIN (contient CIN + date + nom)
    good_cin_pdf = make_minimal_pdf("Carte identite nationale CIN 12345678 Amine Trabelsi delivree le 12/05/2022")
    _, _, ok_cin_html = cit1.post_multipart(
        "request_attachment_store",
        {"csrf_token": cit1.csrf("request_show", id=r_f3), "id": str(r_f3), "requirement_label": "Carte d'identité nationale"},
        [("attachment", "cin_amine.pdf", good_cin_pdf, "application/pdf")],
    )
    check("F3-05", "PDF conforme techniquement enregistré et marqué à vérifier par l'agent (jamais authentique)",
          "Contrôle technique conforme (à vérifier)" in ok_cin_html
          and "ne déclarent jamais un document authentique" in ok_cin_html)

    # 3c. Dépôt d'un PDF incomplet (sans mentions/numéro attendus pour facture)
    incomplete_pdf = make_minimal_pdf("Document texte sans information utile")
    _, _, inc_html = cit1.post_multipart(
        "request_attachment_store",
        {"csrf_token": cit1.csrf("request_show", id=r_f3), "id": str(r_f3), "requirement_label": "Facture récente (eau ou électricité)"},
        [("attachment", "facture_incomplete.pdf", incomplete_pdf, "application/pdf")],
    )
    check("F3-06", "PDF incomplet détecté et signalé avec message explicite",
          "Informations incomplètes" in inc_html and "non détectées" in inc_html)

    # 3d. Dépôt d'une image PNG valide -> vérification humaine requise, et image trop petite -> invalide
    good_png = make_png(320, 320)
    _, _, png_html = cit1.post_multipart(
        "request_attachment_store",
        {"csrf_token": cit1.csrf("request_show", id=r_f3), "id": str(r_f3), "requirement_label": "Contrat de location ou titre de propriété"},
        [("attachment", "contrat_scan.png", good_png, "image/png")],
    )
    check("F3-07", "Image PNG valide marquée Vérification humaine requise",
          "Vérification humaine requise" in png_html and "Fournie" in png_html)

    tiny_png = make_png(80, 80)
    _, _, tiny_html = cit1.post_multipart(
        "request_attachment_store",
        {"csrf_token": cit1.csrf("request_show", id=r_f3), "id": str(r_f3), "requirement_label": "Pièce complémentaire"},
        [("attachment", "flou.png", tiny_png, "image/png")],
    )
    check("F3-08", "Image basse résolution (80x80) signalée comme Fichier invalide",
          "Fichier invalide" in tiny_html and "Résolution trop faible" in tiny_html)

    # 3e. Contrôle d'accès aux pièces justificatives (avant et après prise en charge par agent1)
    att_ids = re.findall(r"action=request_attachment_download&amp;id=(\d+)", tiny_html)
    att_id = att_ids[0] if att_ids else "0"
    check("F3-09", "Citoyen propriétaire télécharge sa pièce (200)",
          cit1.get_bytes("request_attachment_download", id=att_id)[0] == 200)
    check("F3-10", "Autre citoyen bloqué sur le téléchargement d'une pièce (404)",
          cit2.get_bytes("request_attachment_download", follow=False, id=att_id)[0] == 404)
    check("F3-11a", "Agent ne peut pas télécharger une pièce avant prise en charge (404)",
          agent1.get_bytes("request_attachment_download", follow=False, id=att_id)[0] == 404)

    agent1.post("agent_request_claim", {"csrf_token": agent1.csrf("agent_requests"), "id": r_f3})
    check("F3-11", "Agent responsable télécharge la pièce et voit le contrôle sur sa fiche",
          agent1.get_bytes("request_attachment_download", id=att_id)[0] == 200
          and "cin_amine.pdf" in agent1.get("agent_request_show", id=r_f3)[2])
    check("F3-12", "Autre agent non responsable bloqué sur le téléchargement de la pièce (404)",
          agent2.get_bytes("request_attachment_download", follow=False, id=att_id)[0] == 404)
    check("F3-13", "Administrateur bloqué sur le téléchargement de la pièce (403)",
          admin.get_bytes("request_attachment_download", follow=False, id=att_id)[0] == 403)

    # 3f. Dépôt initial de fichier directement à la création de la demande (request_store)
    t_new = cit1.csrf("request_create")
    st_new, hdr_new, _ = cit1.post_multipart(
        "request_store",
        {"csrf_token": t_new, "document_type_id": type_cert},
        [("attachments[0]", "cin_direct.pdf", good_cin_pdf, "application/pdf")],
        follow=False,
    )
    r_new = int(re.search(r"id=(\d+)", hdr_new["Location"]).group(1))
    _, _, new_show = cit1.get("request_show", id=r_new)
    check("F3-14", "Dépôt de pièce directement à la création + détection des pièces restantes manquantes",
          st_new == 302 and "cin_direct.pdf" in new_show and "Pièces obligatoires manquantes" in new_show)

    # 3g. Suppression de pièce par le citoyen propriétaire
    m_del = re.search(r'action="[^"]*request_attachment_delete"[^>]*>.*?name="id" value="(\d+)"', new_show, re.DOTALL)
    del_att_id = m_del.group(1) if m_del else "0"
    _, _, after_del = cit1.post("request_attachment_delete", {
        "csrf_token": cit1.csrf("request_show", id=r_new),
        "id": del_att_id,
        "request_id": str(r_new),
    })
    check("F3-15", "Citoyen peut supprimer sa pièce tant que la demande est modifiable",
          "cin_direct.pdf" not in after_del and "pièce justificative a été supprimée" in after_del)

    ok = sum(1 for r in RESULTS if r[2])
    print(f"\n{ok}/{len(RESULTS)} tests Module 2 avancés réussis")
    sys.exit(0 if ok == len(RESULTS) else 1)


if __name__ == "__main__":
    main()
