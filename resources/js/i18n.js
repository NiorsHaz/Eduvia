import { createI18n } from 'vue-i18n';

const fr = {
    appName: 'Gestion scolaire',
    nav: {
        dashboard: 'Tableau de bord',
        students: 'Élèves',
        guardians: 'Tuteurs',
        staff: 'Personnel',
        structure: 'Structure',
        timetable: 'Emploi du temps',
        attendance: 'Présences',
        gradebook: 'Notes',
        results: 'Résultats',
        reportcards: 'Bulletins',
        finance: 'Finances',
        rules: 'Règles & paramètres',
        governance: 'Gouvernance',
        compliance: 'Conformité',
        support: 'Services aux élèves',
        discipline: 'Discipline',
        safety: 'Sécurité',
        facilities: 'Locaux & maintenance',
        activities: 'Activités parascolaires',
        comms: 'Communication',
        users: 'Utilisateurs',
        audit: 'Journal',
        groups: { school: 'Vie scolaire', academics: 'Pédagogie', admin: 'Administration' },
    },
    common: {
        search: 'Rechercher', new: 'Nouveau', save: 'Enregistrer', cancel: 'Annuler', delete: 'Supprimer',
        edit: 'Modifier', close: 'Fermer', actions: 'Actions', all: 'Tous', none: 'Aucun', loading: 'Chargement…',
        noData: 'Aucune donnée', confirmDelete: 'Confirmer la suppression ?', yes: 'Oui', no: 'Non',
        total: 'Total', details: 'Détails', print: 'Imprimer', export: 'Exporter', filters: 'Filtres',
        language: 'Langue', logout: 'Déconnexion', required: 'Champ obligatoire', saved: 'Enregistré', refresh: 'Rafraîchir',
    },
    attendance: { present: 'Présent', absent: 'Absent', late: 'Retard', excused: 'Justifié', left_early: 'Parti tôt' },
    finance: {
        billed: 'Facturé', collected: 'Encaissé', outstanding: 'Reste à payer', overdue: 'En retard',
        payments: 'Paiements', charges: 'Frais', receipts: 'Reçus', expenses: 'Dépenses',
    },
    activities: {
        title: 'Activités parascolaires', tabActivities: 'Activités', tabMembers: 'Membres', tabEvents: 'Sorties & événements', tabConsents: 'Consentements',
        titleCol: 'Titre', type: 'Type', term: 'Trimestre', advisor: 'Encadrant', members: 'Membres', events: 'Événements', fee: 'Cotisation',
        newActivity: 'Nouvelle activité', capacity: 'Capacité', description: 'Description', student: 'Élève', role: 'Rôle', joinedOn: 'Inscrit le',
        eligibility: 'Éligibilité', eligible: 'Éligible', ineligible: 'Non éligible', checkEligibility: 'Vérifier l\'éligibilité', addMember: 'Ajouter un membre',
        selectActivity: 'Choisir une activité', selectEvent: 'Choisir un événement', startsAt: 'Début', endsAt: 'Fin', location: 'Lieu', transport: 'Transport',
        status: 'Statut', consents: 'Consentements', addEvent: 'Nouvelle sortie', notes: 'Notes', recordConsent: 'Enregistrer un consentement',
        guardian: 'Tuteur', signedAt: 'Signé le', medicalSnapshot: 'Fiche médicale',
    },
    comms: {
        title: 'Communication', tabTemplates: 'Modèles', tabOutbox: 'Envois', tabAnnouncements: 'Annonces',
        key: 'Clé', channel: 'Canal', locale: 'Langue', subject: 'Objet', body: 'Message', approved: 'Approuvé',
        pendingApproval: 'À approuver', approve: 'Approuver', newTemplate: 'Nouveau modèle', template: 'Modèle',
        status: 'Statut', attempts: 'Essais', sentAt: 'Envoyé le', error: 'Erreur', retry: 'Relancer',
        recipient: 'Destinataire', announcement: 'Annonce', audience: 'Audience', recipients: 'Destinataires',
        publishedAt: 'Publié le', newAnnouncement: 'Nouvelle annonce', byRole: 'Par rôle', byClass: 'Par classe',
        byLevel: 'Par niveau', byStudent: 'Par élève', audienceRef: 'Cible', publishAt: 'Publier le',
        queued: 'En attente', sent: 'Envoyé', failed: 'Échoué', nobody: 'Personne',
    },
    roles: { super_admin: 'Super administrateur', director: 'Directeur', academic_director: 'Directeur académique', admin_staff: 'Administration', finance: 'Comptabilité', teacher: 'Enseignant', guardian: 'Tuteur', student: 'Élève', class_supervisor: 'Professeur principal', counsellor: 'Conseiller d’éducation', dean: 'Préfet des études', safeguarding_lead: 'Référent de protection' },
};

const mg = {
    appName: 'Fitantanana sekoly',
    nav: {
        dashboard: 'Tabilao',
        students: 'Mpianatra',
        guardians: 'Mpiandraikitra',
        staff: 'Mpiasa',
        structure: 'Fandaminana',
        timetable: 'Fandaharam-potoana',
        attendance: 'Fanatrehana',
        gradebook: 'Naoty',
        results: 'Valiny',
        reportcards: 'Taratasy',
        finance: 'Vola',
        rules: 'Fitsipika',
        governance: 'Fitondrana',
        compliance: 'Fanarahan-dalàna',
        support: 'Serivisy ho an’ny mpianatra',
        discipline: 'Fitsipika sy fifehezana',
        safety: 'Fiarovana',
        facilities: 'Trano sy fikojakojana',
        activities: 'Asa ivelan\'ny kilasy',
        comms: 'Fifandraisana',
        users: 'Mpampiasa',
        audit: 'Tantarana',
        groups: { school: 'Fiainam-pianarana', academics: 'Fampianarana', admin: 'Fitantanana' },
    },
    common: {
        search: 'Hikaroka', new: 'Vaovao', save: 'Hitahiry', cancel: 'Hanafoana', delete: 'Hamafa',
        edit: 'Hanova', close: 'Hidio', actions: 'Asa', all: 'Rehetra', none: 'Tsy misy', loading: 'Eo am-pakàna…',
        noData: 'Tsy misy angona', confirmDelete: 'Hamafa tokoa?', yes: 'Eny', no: 'Tsia',
        total: 'Fitambarany', details: 'Antsipiriany', print: 'Hanonta', export: 'Hanondrana',
        filters: 'Sivana', language: 'Fiteny', logout: 'Hiala', required: 'Tsy maintsy fenoina', saved: 'Voatahiry', refresh: 'Havaozina',
    },
    attendance: { present: 'Eto', absent: 'Tsy eto', late: 'Tara', excused: 'Nahazo alalana', left_early: 'Niala aloha' },
    finance: { billed: 'Vola tokony aloa', collected: 'Vola voaray', outstanding: 'Sisa aloa', overdue: 'Tara', payments: 'Fandoavana', charges: 'Sarany', receipts: 'Rosià', expenses: 'Fandaniana' },
    comms: { title: 'Fifandraisana', tabTemplates: 'Maodely', tabOutbox: 'Nalefa', tabAnnouncements: 'Filazana', key: 'Fanalahidy', channel: 'Fantsona', locale: 'Fiteny', subject: 'Lohateny', body: 'Hafatra', approved: 'Nekena', pendingApproval: 'Mbola tsy nekena', approve: 'Hanaiky', newTemplate: 'Maodely vaovao', template: 'Maodely', status: 'Toe-javatra', attempts: 'Andrana', sentAt: 'Nalefa tamin’ny', error: 'Hadisoana', retry: 'Hanandrana indray', recipient: 'Mpandray', announcement: 'Filazana', audience: 'Mpihaino', recipients: 'Mpandray', publishedAt: 'Navoaka tamin’ny', newAnnouncement: 'Filazana vaovao', byRole: 'Amin’ny andraikitra', byClass: 'Amin’ny kilasy', byLevel: 'Amin’ny ambaratonga', byStudent: 'Amin’ny mpianatra', audienceRef: 'Tanjon-javatra', publishAt: 'Havoaka amin’ny', queued: 'Miandry', sent: 'Nalefa', failed: 'Tsy tafita', nobody: 'Tsy misy' },
    roles: { super_admin: 'Mpitantana ambony', director: 'Tale', academic_director: 'Tale mpampianatra', admin_staff: 'Fitantanana', finance: 'Vola', teacher: 'Mpampianatra', guardian: 'Mpiandraikitra', student: 'Mpianatra', class_supervisor: 'Mpampianatra lehibe', counsellor: 'Mpanolo-tsaina',  dean: 'Mpitarika fitsipika', safeguarding_lead: 'Mpitantana fiarovana' },
};

const en = {
    appName: 'School management',
    nav: {
        dashboard: 'Dashboard', students: 'Students', guardians: 'Guardians', structure: 'Structure',
        timetable: 'Timetable', attendance: 'Attendance', gradebook: 'Gradebook', results: 'Results',
        reportcards: 'Report cards', finance: 'Finance', rules: 'Rules & settings', users: 'Users', staff: 'Staff',
        governance: 'Governance', compliance: 'Compliance',         support: 'Student services',
        discipline: 'Discipline',
        safety: 'Safety',
        facilities: 'Facilities',
        activities: 'Extracurricular',
        comms: 'Communications',
        audit: 'Audit log', groups: { school: 'School life', academics: 'Academics', admin: 'Administration' },
    },
    common: {
        search: 'Search', new: 'New', save: 'Save', cancel: 'Cancel', delete: 'Delete', edit: 'Edit',
        close: 'Close', actions: 'Actions', all: 'All', none: 'None', loading: 'Loading…',
        noData: 'No data', confirmDelete: 'Delete this record?', yes: 'Yes', no: 'No', total: 'Total',
        details: 'Details', print: 'Print', export: 'Export', filters: 'Filters', language: 'Language',
        logout: 'Sign out', required: 'Required', saved: 'Saved', refresh: 'Refresh',
    },
    attendance: { present: 'Present', absent: 'Absent', late: 'Late', excused: 'Excused', left_early: 'Left early' },
    finance: { billed: 'Billed', collected: 'Collected', outstanding: 'Outstanding', overdue: 'Overdue', payments: 'Payments', charges: 'Charges', receipts: 'Receipts', expenses: 'Expenses' },
    comms: {
        title: 'Communications', tabTemplates: 'Templates', tabOutbox: 'Outbox', tabAnnouncements: 'Announcements',
        key: 'Key', channel: 'Channel', locale: 'Locale', subject: 'Subject', body: 'Message', approved: 'Approved',
        pendingApproval: 'Pending', approve: 'Approve', newTemplate: 'New template', template: 'Template',
        status: 'Status', attempts: 'Attempts', sentAt: 'Sent at', error: 'Error', retry: 'Retry',
        recipient: 'Recipient', announcement: 'Announcement', audience: 'Audience', recipients: 'Recipients',
        publishedAt: 'Published at', newAnnouncement: 'New announcement', byRole: 'By role', byClass: 'By class',
        byLevel: 'By level', byStudent: 'By student', audienceRef: 'Target', publishAt: 'Publish at',
        queued: 'Queued', sent: 'Sent', failed: 'Failed', nobody: 'Nobody',
    },
    roles: { super_admin: 'Super administrator', director: 'Director', academic_director: 'Academic director', admin_staff: 'Admin staff', finance: 'Finance', teacher: 'Teacher', guardian: 'Guardian', student: 'Student', class_supervisor: 'Class supervisor', counsellor: 'Counsellor', dean: 'Dean', safeguarding_lead: 'Safeguarding lead' },
};

export const i18n = createI18n({
    legacy: false,
    locale: localStorage.getItem('school_locale') || 'fr',
    fallbackLocale: 'fr',
    messages: { fr, mg, en },
});

export function setLocale(locale) {
    i18n.global.locale.value = locale;
    localStorage.setItem('school_locale', locale);
}

export const locales = [
    { code: 'fr', label: 'Français' },
    { code: 'mg', label: 'Malagasy' },
    { code: 'en', label: 'English' },
];
