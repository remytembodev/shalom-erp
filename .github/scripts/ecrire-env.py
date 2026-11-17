"""Écrit backend/.env pour la production à partir des secrets GitHub (jamais enregistrés dans le dépôt)."""
import os
import sys


def valeur(v: str) -> str:
    # Entre apostrophes, le fichier .env prend la valeur telle quelle ; sinon on échappe entre guillemets
    if "'" not in v and "\n" not in v:
        return "'" + v + "'"
    return '"' + v.replace("\\", "\\\\").replace('"', '\\"').replace("$", "\\$").replace("\n", "\\n") + '"'


e = os.environ.get
manquants = [n for n in ("DB_HOST", "DB_DATABASE", "DB_USERNAME", "DB_PASSWORD", "DEPLOY_TOKEN") if not e(n)]
if manquants:
    sys.exit("Secrets GitHub manquants : " + ", ".join(manquants))
if len(e("DEPLOY_TOKEN")) < 20:
    sys.exit("Le secret DEPLOY_TOKEN doit contenir au moins 20 caractères.")

lignes = {
    "APP_NAME": "Shalom ERP", "APP_ENV": "production", "APP_KEY": e("APP_KEY", ""), "APP_DEBUG": "false",
    "APP_URL": e("APP_URL"), "APP_TIMEZONE": e("APP_TIMEZONE") or "Africa/Kinshasa", "APP_LOCALE": "fr", "APP_FALLBACK_LOCALE": "fr",
    "LOG_CHANNEL": "daily", "LOG_LEVEL": "warning",
    "DB_CONNECTION": "mysql", "DB_HOST": e("DB_HOST"), "DB_PORT": e("DB_PORT") or "3306",
    "DB_DATABASE": e("DB_DATABASE"), "DB_USERNAME": e("DB_USERNAME"), "DB_PASSWORD": e("DB_PASSWORD"),
    "SESSION_DRIVER": "database", "SESSION_LIFETIME": "120", "SESSION_SECURE_COOKIE": "true", "SESSION_ENCRYPT": "true",
    "CACHE_STORE": "database", "QUEUE_CONNECTION": "sync", "FILESYSTEM_DISK": "local",
    "DEPLOY_TOKEN": e("DEPLOY_TOKEN"),
    # E-mails : envoyés seulement si le secret MAIL_HOST est renseigné
    "MAIL_MAILER": "smtp" if e("MAIL_HOST") else "log", "MAIL_HOST": e("MAIL_HOST", ""), "MAIL_PORT": e("MAIL_PORT") or "587",
    "MAIL_USERNAME": e("MAIL_USERNAME", ""), "MAIL_PASSWORD": e("MAIL_PASSWORD", ""),
    "MAIL_FROM_ADDRESS": e("MAIL_FROM_ADDRESS") or e("MAIL_USERNAME") or "erp@example.com", "MAIL_FROM_NAME": "Shalom Ekenge Services",
    # WhatsApp : envoyé seulement si le secret WHATSAPP_TOKEN est renseigné
    "WHATSAPP_MODE": "meta" if e("WHATSAPP_TOKEN") else "log", "WHATSAPP_TOKEN": e("WHATSAPP_TOKEN", ""),
    "WHATSAPP_NUMERO_ID": e("WHATSAPP_NUMERO_ID", ""), "WHATSAPP_MODELE": "notification_erp", "WHATSAPP_LANGUE": "fr",
    "WHATSAPP_VERSION": e("WHATSAPP_VERSION") or "v21.0",
}
with open("backend/.env", "w", encoding="utf-8") as f:
    for cle, v in lignes.items():
        f.write(f"{cle}={valeur(v or '')}\n")
print("backend/.env écrit (" + str(len(lignes)) + " réglages).")
