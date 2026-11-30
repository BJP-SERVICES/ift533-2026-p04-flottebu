/**
 * FlotteBus - Client API REST Centralisé
 * Fait la passerelle entre l'interface utilisateur et le backend PHP (Cassandra / Redis)
 */

const API_CONFIG = {
    // Détecte automatiquement l'hôte courant ou pointe sur le port 8080 en développement local
    BASE_URL: (window.location.protocol.startsWith('http')) 
        ? (window.location.origin + '/api') 
        : 'http://localhost:8080/api',
    TOKEN_KEY: 'flottebus_token'
};

const Api = {
    getToken() {
        return localStorage.getItem(API_CONFIG.TOKEN_KEY) || sessionStorage.getItem(API_CONFIG.TOKEN_KEY);
    },

    setToken(token) {
        localStorage.setItem(API_CONFIG.TOKEN_KEY, token);
        sessionStorage.setItem(API_CONFIG.TOKEN_KEY, token);
    },

    clearToken() {
        localStorage.removeItem(API_CONFIG.TOKEN_KEY);
        sessionStorage.removeItem(API_CONFIG.TOKEN_KEY);
    },

    async request(endpoint, options = {}) {
        const url = `${API_CONFIG.BASE_URL}${endpoint}`;
        const headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            ...(options.headers || {})
        };

        const token = this.getToken();
        if (token) {
            headers['Authorization'] = `Bearer ${token}`;
        }

        try {
            const response = await fetch(url, {
                ...options,
                headers
            });

            const data = await response.json().catch(() => null);

            if (!response.ok) {
                const errorMsg = data?.error || `Erreur serveur (${response.status})`;
                return { success: false, error: errorMsg, status: response.status, data };
            }

            return data || { success: true };
        } catch (networkError) {
            console.warn(`[FlotteBus API] Mode hors-ligne ou serveur distant injoignable sur ${url}:`, networkError.message);
            // Retourner une réponse d'erreur réseau exploitable
            return {
                success: false,
                isNetworkError: true,
                error: "Serveur API non disponible sur http://localhost:8080. Vérifiez que le conteneur Docker est démarré."
            };
        }
    },

    // --- AUTHENTIFICATION ---
    async login(identifiant, password) {
        const res = await this.request('/auth/login', {
            method: 'POST',
            body: JSON.stringify({ identifiant, password })
        });
        if (res.success && res.data?.token) {
            this.setToken(res.data.token);
            sessionStorage.setItem('flottebus_session', JSON.stringify(res.data.user));
        }
        return res;
    },

    async logout() {
        await this.request('/auth/logout', { method: 'POST' });
        this.clearToken();
        sessionStorage.removeItem('flottebus_session');
    },

    async getMe() {
        return await this.request('/auth/me');
    },

    // --- CARS ---
    async getCars(params = {}) {
        const q = new URLSearchParams(params).toString();
        return await this.request(`/cars${q ? '?' + q : ''}`);
    },

    async saveCar(carData) {
        if (carData.id) {
            return await this.request(`/cars/${carData.id}`, {
                method: 'PUT',
                body: JSON.stringify(carData)
            });
        }
        return await this.request('/cars', {
            method: 'POST',
            body: JSON.stringify(carData)
        });
    },

    async deleteCar(id) {
        return await this.request(`/cars/${id}`, { method: 'DELETE' });
    },

    // --- CHAUFFEURS ---
    async getChauffeurs(params = {}) {
        const q = new URLSearchParams(params).toString();
        return await this.request(`/chauffeurs${q ? '?' + q : ''}`);
    },

    async saveChauffeur(chfData) {
        if (chfData.id) {
            return await this.request(`/chauffeurs/${chfData.id}`, {
                method: 'PUT',
                body: JSON.stringify(chfData)
            });
        }
        return await this.request('/chauffeurs', {
            method: 'POST',
            body: JSON.stringify(chfData)
        });
    },

    async deleteChauffeur(id) {
        return await this.request(`/chauffeurs/${id}`, { method: 'DELETE' });
    },

    // --- TRAJETS ---
    async getTrajets(params = {}) {
        const q = new URLSearchParams(params).toString();
        return await this.request(`/trajets${q ? '?' + q : ''}`);
    },

    async saveTrajet(trajetData) {
        if (trajetData.id) {
            return await this.request(`/trajets/${trajetData.id}`, {
                method: 'PUT',
                body: JSON.stringify(trajetData)
            });
        }
        return await this.request('/trajets', {
            method: 'POST',
            body: JSON.stringify(trajetData)
        });
    },

    async annulerTrajet(id) {
        return await this.request(`/trajets/${id}/annuler`, { method: 'POST' });
    },

    // --- PLANNINGS ---
    async getPlannings(params = {}) {
        const q = new URLSearchParams(params).toString();
        return await this.request(`/plannings${q ? '?' + q : ''}`);
    },

    async getChauffeurPlanning() {
        return await this.request('/chauffeurs/me/planning');
    },

    // --- ADMINISTRATEURS ---
    async getAdmins() {
        return await this.request('/administrateurs');
    },

    async saveAdmin(adminData) {
        if (adminData.id) {
            return await this.request(`/administrateurs/${adminData.id}`, {
                method: 'PUT',
                body: JSON.stringify(adminData)
            });
        }
        return await this.request('/administrateurs', {
            method: 'POST',
            body: JSON.stringify(adminData)
        });
    },

    async deleteAdmin(id) {
        return await this.request(`/administrateurs/${id}`, { method: 'DELETE' });
    },

    // --- GPS & GÉOLOCALISATION ---
    async sendGpsPosition(data) {
        return await this.request('/gps/position', {
            method: 'POST',
            body: JSON.stringify(data)
        });
    },

    async getLiveCars() {
        return await this.request('/gps/cars');
    },

    async getGpsHistory(carId, jour) {
        return await this.request(`/gps/cars/${carId}/historique?jour=${jour || ''}`);
    },

    async getGpsProximite(lat, lon, rayon = 20) {
        return await this.request(`/gps/proximite?lat=${lat}&lon=${lon}&rayon=${rayon}`);
    },

    async getEta(carId, trajetId) {
        return await this.request(`/gps/cars/${carId}/eta?trajet_id=${trajetId}`);
    },

    // --- VOYAGEURS & RÉSERVATIONS (ESPACE VOYAGEUR) ---
    async getDeparts(villeDepart, date) {
        const q = new URLSearchParams();
        if (villeDepart) q.append('ville_depart', villeDepart);
        if (date) q.append('date', date);
        return await this.request(`/departs?${q.toString()}`);
    },

    async getSieges(departId) {
        return await this.request(`/departs/${departId}/sieges`);
    },

    async reserverSiege(data) {
        return await this.request('/reservations', {
            method: 'POST',
            body: JSON.stringify(data)
        });
    },

    async getReservation(reference) {
        return await this.request(`/reservations/${reference}`);
    },

    // --- STATISTIQUES & KPIs ---
    async getDashboardStats() {
        return await this.request('/statistiques/dashboard');
    },

    async getStatsVitesses() {
        return await this.request('/statistiques/vitesses');
    },

    async getStatsRetards() {
        return await this.request('/statistiques/retards');
    },

    async getStatsRemplissage() {
        return await this.request('/statistiques/remplissage');
    },

    async getStatsVoyages() {
        return await this.request('/statistiques/voyages');
    }
};

// Exposer globalement
window.Api = Api;
