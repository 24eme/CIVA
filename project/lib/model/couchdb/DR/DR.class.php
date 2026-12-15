<?php
class DR extends BaseDR implements InterfaceProduitsDocument, IUtilisateursDocument, InterfaceDeclarantDocument {

    const ETAPE_EXPLOITATION = 'exploitation';
    const ETAPE_REPARTITION = 'repartition';
    const ETAPE_RECOLTE = 'recolte';
    const ETAPE_AUTRES = 'autres';
    const ETAPE_STOCKAGE = 'stockage';
    const ETAPE_VALIDATION = 'validation';

    public static $_etapes = array(DR::ETAPE_EXPLOITATION, DR::ETAPE_REPARTITION, DR::ETAPE_RECOLTE, DR::ETAPE_AUTRES, DR::ETAPE_STOCKAGE, DR::ETAPE_VALIDATION);
    protected $utilisateurs_document = null;
    protected $declarant_document = null;


    public function  __construct() {
        parent::__construct();
        $this->initDocuments();
    }

    public function __clone() {
        parent::__clone();
        $this->identifiant = $this->cvi;
        $this->declarant->remove('intitule');
        $this->initDocuments();
    }

    protected function initDocuments() {
        $this->utilisateurs_document = new UtilisateursDocument($this);
        $this->declarant_document = new DeclarantDocument($this);
    }

    public function storeStorage() {
        $etablissement = $this->getEtablissementObject();
        $lieux = $etablissement->getLieuxStockage(false, $this->identifiant);
        foreach($lieux as $lieu) {
            $this->stockage->add($lieu->numero, $lieu);
        }
    }

    public function constructId() {
        $this->set('_id', 'DR-' . $this->cvi . '-' . $this->campagne);
    }

    /**
     *
     * @param string $etape
     * @return boolean
     */
    public function addEtape($etape) {
        if (!in_array($etape, self::$_etapes)) {
            throw new sfException("etape does not exist");
        }

        $indexEtape = array_search($etape, self::$_etapes);
        if($this->exist('etape') && $this->etape && $indexEtape < array_search($this->etape, self::$_etapes)) {
            return false;
        }

        $this->add('etape', $etape);

        return true;
    }

    /**
     *
     */
    public function removeVolumes() {
        $this->lies = null;
        if($this->exist('recolte/certification/genre')) {
            $this->recolte->certification->genre->removeVolumes();
        }
    }

    public function getProduits() {
        return $this->recolte->getProduits();
    }

    public function getProduitsDetails() {

        return $this->recolte->getProduitsDetails();
    }

    /**
     *
     * @return float
     */
    public function getTotalSuperficie() {
        $v = 0;
        foreach($this->recolte->getNoeudAppellations()->filter('^appellation_') as $appellation) {
            $v += $appellation->getTotalSuperficie();
        }
        return $v;
    }

    /**
     *
     * @return float
     */
    public function getTotalVolume() {
        $v = 0;
        foreach($this->recolte->getNoeudAppellations()->filter('^appellation_') as $appellation) {
            $v += $appellation->getTotalVolume();
        }
        return $v;
    }

    /**
     *
     * @return float
     */
    public function getVolumeRevendique() {
        $v = 0;
        foreach($this->recolte->getNoeudAppellations()->filter('^appellation_') as $appellation) {
            $v += $appellation->getVolumeRevendique();
        }
        return $v;
    }

    /**
     *
     * @return float
     */
    public function getDplc() {
        $v = 0;
        foreach($this->recolte-getNoeudAppellations()->filter('^appellation_') as $appellation) {
            $v += $appellation->getDplc();
        }
        return $v;
    }

    /**
     *
     * @return float
     */
    public function getTotalCaveParticuliere() {
        $v = 0;
        if(!$this->exist('/recolte/certification/genre')) {
            return $v;
        }
        foreach($this->recolte->certification->genre->filter('^appellation_') as $appellation) {
            $v += $appellation->getTotalCaveParticuliere();
        }
        return $v;
    }

    /**
     *
     * @return float
     */
    public function getRatioLies() {
        if (!($v = $this->getTotalCaveParticuliere())) {
            return 0;
        }

        if ($this->recolte->certification->genre->exist('appellation_VINTABLE')) {
            $v -= $this->recolte->certification->genre->get('appellation_VINTABLE')->getTotalCaveParticuliere();
        }

        if($v <= 0) {
            return 0;
        }

        return $this->lies / $v;
    }

    /**
     *
     * @return float
     */
    public function getLies(){
        $v = $this->_get('lies');
        if(!$v)
            return 0;
        else
            return $v;
    }

    /**
     *
     * @return boolean
     */
    public function canUpdate() {
        return !$this->exist('modifiee') || !$this->modifiee;
    }

    /**
     *
     * @return boolean
     */
    public function isValideeCiva() {
        if ($this->exist('modifiee')) {
            return $this->modifiee;
        }
        return false;
    }

    /**
     *
     * @return boolean
     */
    public function isValideeTiers() {
        if ($this->exist('validee')) {
            return $this->validee;
        }
        return false;
    }

    /**
     *
     * @param Tiers $tiers
     */
    public function validate($date = null, $compte_id = null){
        $this->update();
        $this->cleanNoeuds();
        $this->remove('etape');
        if(!$date) {
            $date = date('Y-m-d');
        }

        $dateObject = new DateTime($date);

        $this->add('modifiee', $dateObject->format('Y-m-d'));
        if($compte_id) {
            $this->add("modifiee_par", $this->getValideeParByCompteId($compte_id));
        }
        if (!$this->exist('validee') || !$this->validee) {
            $this->add('validee', $dateObject->format('Y-m-d'));
            if($compte_id) {
                $this->add("validee_par", $this->getValideeParByCompteId($compte_id));
            }
        }

        if ($compte_id) {
            $this->utilisateurs_document->addValidation($compte_id, $dateObject->format('d/m/Y'));
        }
    }

    protected function getValideeParByCompteId($compte_id) {
        if($this->hasDateDepotMairie()) {

            return DRClient::VALIDEE_PAR_CIVA;
        }

        if($compte_id == "COMPTE-auto") {

            return DRClient::VALIDEE_PAR_AUTO;
        }

        $compte = CompteClient::getInstance()->find($compte_id);

        if(!$compte) {
            $compte = CompteClient::getInstance()->find($compte_id);
        }

        if(!$compte) {

            return null;
        }

        $compte_dr = $this->getEtablissementObject()->getMasterCompte();

        if($compte instanceof Compte && $compte->hasDroit(Roles::OPERATEUR)) {

            return DRClient::VALIDEE_PAR_CIVA;
        }

        if($compte instanceof Compte && $compte->getSociete()->_id != $compte_dr->getSociete()->_id) {

            return $compte->getNom();
        }

        return DRClient::VALIDEE_PAR_RECOLTANT;
    }

    public function devalidate(){
        $this->remove('validee');
        $this->remove('modifiee');
    }

    public function emailSended(){
        if($this->exist('en_attente_envoi') && $this->en_attente_envoi){
            $this->remove('en_attente_envoi');
        }
    }

    public function isHumanlyModifiee() {
        return ($this->exist('modifiee') && $this->get('modifiee') && is_array($this->utilisateurs_document->getLastEdition()) && count($this->utilisateurs_document->getLastEdition()) && $this->get('modifiee') != $this->get('validee'));
    }

    /**
     *
     * @return string
     */
    public function getDateModifieeFr() {
        return preg_replace('/(\d+)\-(\d+)\-(\d+)/', '\3/\2/\1', $this->get('modifiee'));
    }

    /**
     *
     * @return string
     */
    public function getDateValideeFr() {
        return preg_replace('/(\d+)\-(\d+)\-(\d+)/', '\3/\2/\1', $this->get('validee'));
    }

    /**
     *
     * @return float
     */
    public function getJeunesVignes(){
        $v = $this->_get('jeunes_vignes');
        if(!$v)
            return 0;
        else
            return $v;
    }

    /**
     *
     * @return boolean
     */
    public function cleanNoeuds() {

        return $this->recolte->cleanAllNodes();
    }

    /**
     *
     * @param array $params
     */
    public function update($params = array()) {
        parent::update($params);
        $u = $this->add('updated', 1);
    }

    public function getConfigurationCampagne() {

        return ConfigurationClient::getConfiguration($this->getDateConfiguration());
    }

    public function getDateConfiguration() {

        return $this->campagne."-10-01";
    }

    public function getConfig() {

        return $this->getConfigurationCampagne();
    }

    public function getConfiguration() {

        return $this->getConfigurationCampagne();
    }

    public function setCampagne($campagne) {
        $produits_to_remove = array();
        foreach($this->recolte->getProduits() as $produit) {
            if(!$this->getConfig()->exist(HashMapper::convert($produit->getHash()))) {
                $produits_to_remove[$produit->getHash()] = $produit->getHash();
            }
        }
        foreach($produits_to_remove as $hash) {
            $this->remove($hash);
        }
        $details_to_remove = array();
        foreach($this->recolte->getProduitsDetails() as $detail) {
            if($detail->vtsgn && !$detail->getCepage()->getConfig()->hasVtsgn()) {
                $details_to_remove[$detail->getHash()] = $detail->getHash();
            }
        }
        foreach($details_to_remove as $hash) {
            $this->remove($hash);
        }
        $this->cleanNoeuds();

        return $this->_set('campagne', $campagne);
    }

    public function getRecoltantObject() {
        return $this->getEtablissement();
    }

    public function save() {
        $this->famille_calculee = $this->calculFamille();
        parent::save();
    }

    public function generateUrl($route, $params) {

        return sfContext::getInstance()->getRouting()->generate($route, $params);
    }

    public function check() {
        $validLogVigilance = array();
        $validLogErreur = array();
        foreach ($this->recolte->getAppellations() as $appellation) {
            if($appellation->getKey() != "appellation_VINTABLE") {
                foreach($appellation->getAcheteursArray() as $typeCvi =>$volume) {
                    if($volume > 0 && !preg_match("/^.+_6/", $typeCvi)) {
                        array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $appellation->getHash())), 'log' => $appellation->getLibelle(), 'info' => "Vous ne pouvez pas vendre de volume à un acheteur hors de la région Alsace pour cette appellation :"));
                    }
                }
            }

            foreach ($appellation->getMentions() as $mention) {
                if($mention->getTotalSuperficie() != 0) {
                    $appellation_key = $mention->getAppellation()->getKey();
                    if($mention->getKey() != "mention") {
                        $appellation_key = $mention->getKey();
                    }
                    $acheteursByType = $this->get('acheteurs')->getNoeudAppellations()->get($appellation_key);
                    foreach($acheteursByType as $type => $cvis) {
                        if(!$cvis instanceof acCouchdbJson) {
                            continue;
                        }
                        foreach($cvis as $cvi) {
                            if(round($mention->getVolumeAcheteur($cvi, $type), 2) == 0) {
                                $acheteur = EtablissementClient::getInstance()->findByCvi($cvi, acCouchdbClient::HYDRATE_JSON);
                                array_push($validLogVigilance, array('url' => $this->generateUrl("dr_recolte_noeud", array("id" => $this->_id, "hash" => $mention->getHash())), 'log' => sprintf("%s / %s", $appellation->getLibelle(), ($acheteur) ? $acheteur->nom : $cvi), 'info' => "Vous n'avez déclaré aucune vente pour cette appellation / acheteur"));
                            }
                        }
                    }
                }

                if($mention->getRendementRecoltant() >= 1000) {
                    array_push($validLogErreur, array('url' => $this->generateUrl("dr_recolte_noeud", array("id" => $this->_id, "hash" => $mention->getHash())), 'log' => $appellation->getLibelle(), 'info' => "Vérifiez votre saisie, nous avons constaté un rendement excessif dans l'appellation"));
                }

              foreach ($mention->getLieux() as $lieu) {
                if ($lieu->getTotalSuperficie() == 0 && $lieu->getTotalVolume()) {
                    array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $lieu->getHash())), 'log' => $lieu->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_volume_sans_superfice')));
                } elseif($lieu->getTotalSuperficie() == 0 && ($mention->getConfig()->hasManyLieu() || $mention->getKey() == 'mention')) {
                    array_push($validLogVigilance, array('url' => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $lieu->getHash())), 'log' => $lieu->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_superficie_zero')));
                }

                //check le lieu
                if ($lieu->isNonSaisie()) {
                    array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $lieu->getHash())), 'log' => $lieu->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_lieu_non_saisie')));

                    continue;
                }

                $this->checkNoeudVci($lieu, $validLogErreur, $validLogVigilance);
                $this->checkNoeudRecapitulatif($lieu, $validLogErreur, $validLogVigilance);
                $this->checkNoeudRecapitulatifVentes($lieu, $validLogErreur, $validLogVigilance);

                foreach ($lieu->getCouleurs() as $couleur) {
                    $this->checkNoeudRecapitulatif($couleur, $validLogErreur, $validLogVigilance);
                    $this->checkNoeudRecapitulatifVentes($couleur, $validLogErreur, $validLogVigilance);
                    foreach ($couleur->getConfig()->getCepages() as $cepage_config) {
                        $hashCepage = HashMapper::inverse($cepage_config->getHash());

                        if ($cepage_config->hasMinQuantite() && $lieu->getTotalVolumeForMinQuantite() > 0) {
                            if(!$this->exist($hashCepage) && $lieu->getTotalVolumeForMinQuantiteByCouleurCepage("rose") > 0 && $cepage_config->getKey() == 'RBRS') {
                                array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => HashMapper::inverse($cepage_config->getHash()))), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage_config->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_pas_rebeches')));
                            } elseif(!$this->exist($hashCepage) && $lieu->getTotalVolumeForMinQuantiteByCouleurCepage("blanc") > 0 && $cepage_config->getKey() == 'RBBL') {
                                array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => HashMapper::inverse($cepage_config->getHash()))), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage_config->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_pas_rebeches')));
                            }
                        }

                        if ($cepage_config->hasMinQuantite() && $cepage_config->getKey() == 'RBRS' && $this->exist($hashCepage) && $lieu->getTotalVolumeForMinQuantiteByCouleurCepage("rose") == 0) {
                            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => HashMapper::inverse($cepage_config->getHash()))), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage_config->getLibelle(), 'info' => "Vous ne pouvez pas déclarer des rebèches de cette couleur"));
                            $this->remove($hashCepage);
                        } elseif($cepage_config->hasMinQuantite() && $cepage_config->getKey() == 'RBBL' && $this->exist($hashCepage) && $lieu->getTotalVolumeForMinQuantiteByCouleurCepage("blanc") == 0) {
                            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => HashMapper::inverse($cepage_config->getHash()))), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage_config->getLibelle(), 'info' => "Vous ne pouvez pas déclarer des rebèches de cette couleur"));
                            $this->remove($hashCepage);
                        }

                        if(!$this->exist($hashCepage)) {
                            continue;
                        }

                        $cepage = $this->get($hashCepage);
                        $this->checkNoeudVci($cepage, $validLogErreur, $validLogVigilance);
                        $this->checkNoeudRecapitulatif($cepage, $validLogErreur, $validLogVigilance);
                        $this->checkNoeudRecapitulatifVentes($cepage, $validLogErreur, $validLogVigilance);
                        $totalVolRevendique = $cepage->getTotalVolume(true);

                        if($totalVolRevendique == 0 && $cepage->getConfig()->hasMinQuantite() && $lieu->getTotalVolumeForMinQuantite() == 0) {
                            $couleur->remove($key);
                            continue;
                        }

                        //Vérifie si aucune des colonnes d'un cépage est saisi
                        if ($cepage->isNonSaisie()) {
                            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepage->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cepage_non_saisie')));

                            continue;
                        }

                        // vérifie le trop plein de DPLC
                        if (preg_match("|appellation_ALSACEBLANC/mention$|", $mention->getHash()) && $cepage->getConfig()->hasRendementCepage() && round(($cepage->getDplc() - $cepage->getLies()),2) > 0 && !$couleur->getConfig()->get('cepages/ED')->isSuperficieRequired()) {
                            array_push($validLogVigilance, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepage->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_dplc')));
                        }

                        foreach ($cepage->filter('detail') as $details) {
                            foreach ($details as $detail) {
                                $detail_nom = '';
                                if ($detail->denomination != '' || $detail->vtsgn != '') {
                                    $detail_nom .= ' - ';
                                }
                                if ($detail->denomination != '')
                                    $detail_nom .= $detail->denomination . ' ';
                                if ($detail->vtsgn != '')
                                    $detail_nom .= $detail->vtsgn . ' ';

                                if ($cepage_config->isSuperficieRequired() && $detail->superficie <= 0) {
                                    array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepage->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage->getLibelle() . $detail_nom, 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_superficie_zero_detail')));
                                }

                                if($cepage_config->hasLieuEditable() && !$detail->lieu) {
                                    array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepage->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage->getLibelle() . $detail_nom, 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_lieudit_non_saisie_detail')));
                                }

                                if ($detail->lies > ($detail->cave_particuliere + $detail->getTotalVolumeAcheteurs('mouts'))) {
                                    array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepage->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage->getLibelle() . $detail_nom, 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_usages_industriels_superieur_volume_sur_place')));

                                    continue;
                                }

                                if ($detail->isNonSaisie()) {
                                    array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepage->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage->getLibelle() . $detail_nom, 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_detail_non_saisie')));

                                    continue;
                                }

                                if ($detail->vci > 0 && !$detail->canHaveVci()) {
                                    array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepage->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage->getLibelle() . $detail_nom, 'info' => "Le VCI n'est pas autorisé pour ce produit"));

                                    continue;
                                }

                                if ($detail->hasMotifNonRecolteLibelle() && $detail->getMotifNonRecolteLibelle() == "Assemblage Edelzwicker") {
                                    if (!$couleur->exist('cepage_ED') || !$couleur->cepage_ED->getTotalVolume()) {
                                        array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepage->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepage->getLibelle() . $detail_nom, 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_ED_non_saisie')));
                                    }
                                }
                            }
                        }
                    }

                    /* Contrôle des rebeches */
                    $configMinQuantite = null;
                    $configMaxQuantite = null;
                    $volumeRevendiqueLimiteQuantite = 0;
                    $volumeCaveParticuliereLimiteQuantite = 0;
                    $volumeAcheteursLimiteQuantite = [];
                    $cepageRebeche = null;
                    $bloquant_rebeche = false;

                    foreach ($couleur->getCepages() as $cepage) {
                        if (!$cepage->getConfig()->hasMinQuantite() && !$cepage->getConfig()->hasMaxQuantite()) {
                            continue;
                        }
                        if ($cepage->getConfig()->hasMinQuantite()) {
                            $configMinQuantite = round($cepage->getConfig()->get('attributs/min_quantite'), 2);
                        }
                        if ($cepage->getConfig()->hasMaxQuantite()) {
                            $configMaxQuantite = round($cepage->getConfig()->get('attributs/max_quantite'), 2);
                        }
                        $volumeRevendiqueLimiteQuantite += $cepage->getTotalVolume(true);
                        $volumeCaveParticuliereLimiteQuantite += $cepage->getTotalCaveParticuliere();
                        foreach($cepage->getVolumeAcheteurs('cooperatives', false) as $cvi => $volume) {
                            if(!isset($volumeAcheteursLimiteQuantite[$cvi])) {
                                $volumeAcheteursLimiteQuantite[$cvi] = 0;
                            }
                            $volumeAcheteursLimiteQuantite[$cvi] += $volume;
                        }
                        $cepageRebeche = $cepage;
                    }

                    //Vérifie le min rebeche autorisé
                    if ($configMinQuantite) {
                        $totalVolRatioMin = round($lieu->getTotalVolumeForMinQuantite() * $configMinQuantite, 2);
                        if ($totalVolRatioMin > $volumeRevendiqueLimiteQuantite) {
                            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepageRebeche->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepageRebeche->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_min_quantite')));
                            $bloquant_rebeche = true;
                        }
                    }

                    //Vérifie le max rebeche autorisé
                    if ($configMaxQuantite) {
                        $totalVolRatioMax = round($lieu->getTotalVolumeForMinQuantite() * $configMaxQuantite, 2);
                        if ($totalVolRatioMax < $volumeRevendiqueLimiteQuantite) {
                            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepageRebeche->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepageRebeche->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_max_quantite')));
                            $bloquant_rebeche = true;
                        }
                    }

                    if ($configMinQuantite || $configMaxQuantite) {
                        foreach($lieu->getVolumeAcheteursForMinQuantite() as $cvi => $volume) {
                            $volume_min = round($volume * $configMinQuantite, 2);
                            $volume_max = round($volume * $configMaxQuantite, 2);
                            $volume_acheteur = (isset($volumeAcheteursLimiteQuantite[$cvi])) ? $volumeAcheteursLimiteQuantite[$cvi] : 0;
                            if (!$bloquant_rebeche && $configMinQuantite && $volume_acheteur < $volume_min) {
                                array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepageRebeche->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepageRebeche->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_rebeches_repartition')));
                                $bloquant_rebeche = true;
                                break;
                            }
                            if (!$bloquant_rebeche && $configMaxQuantite && $volume_acheteur > $volume_max) {
                                array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepageRebeche->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepageRebeche->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_rebeches_repartition')));
                                $bloquant_rebeche = true;
                                break;
                            }
                        }

                        if(!$bloquant_rebeche && $volumeAcheteursLimiteQuantite > 0 && count($volumeAcheteursLimiteQuantite) != count($lieu->getVolumeAcheteursForMinQuantite())) {
                            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepageRebeche->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepageRebeche->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_rebeches_repartition')));
                                $bloquant_rebeche = true;
                                break;
                        }

                        $volume_cave_particuliere_min = round($lieu->getTotalCaveParticuliereForMinQuantite() * $configMinQuantite, 2);
                        $volume_cave_particuliere_max = round($lieu->getTotalCaveParticuliereForMinQuantite() * $configMaxQuantite, 2);

                        if(!$bloquant_rebeche && $configMinQuantite && $volumeCaveParticuliereLimiteQuantite < $volume_cave_particuliere_min) {
                            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepageRebeche->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepageRebeche->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_rebeches_repartition')));
                            $bloquant_rebeche = true;
                        }

                        if(!$bloquant_rebeche && $configMaxQuantite && $volumeCaveParticuliereLimiteQuantite > $volume_cave_particuliere_max) {
                            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $cepageRebeche->getHash())), 'log' => $lieu->getLibelleWithAppellation() . ' - ' . $cepageRebeche->getLibelle(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_cremant_rebeches_repartition')));
                            $bloquant_rebeche = true;
                        }
                    }
                    /* Fin de contrôle des rebeches */
                }
              }
            }
        }

        if($this->exist('stockage')) {
            foreach($this->document->stockage as $stockage) {
                $produits = is_array($stockage->getProduits()) ? $stockage->getProduits() : $stockage->getProduits()->toArray();
                $stocks_negatifs = array_filter($produits, function ($produit) {
                    return $produit < 0;
                });

                if (empty($stocks_negatifs) === false) {
                    array_push($validLogErreur, array('url' => $this->generateUrl("dr_stockage", array("id" => $this->_id)), 'log' => "Répartition du stockage", 'info' => "Trop de volume déclaré dans le lieu de stockage"));                }
            }
        }

        if($this->exist('jus_raisin_superficie') && $this->exist('jus_raisin_volume') && $this->jus_raisin_superficie > 0 && !$this->jus_raisin_volume) {
            array_push($validLogErreur, array('url' => $this->generateUrl("dr_autres", array("id" => $this->_id)), 'log' => "Jus de raisin", 'info' => "Vous n'avez pas saisi le volume"));
        }

        if($this->exist('jus_raisin_superficie') && $this->exist('jus_raisin_volume') && $this->jus_raisin_volume > 0 && !$this->jus_raisin_superficie) {
            array_push($validLogErreur, array('url' => $this->generateUrl("dr_autres", array("id" => $this->_id)), 'log' => "Jus de raisin", 'info' => "Vous n'avez pas saisi la superficie"));
        }

        return array('erreur' => $validLogErreur, 'vigilance' => $validLogVigilance);
    }

    protected function checkNoeudVci($noeud, &$validLogErreur, &$validLogVigilance) {
        if(!$noeud->getConfig()->getRendementVci() || !$noeud->hasRecapitulatif()) {
            return;
        }
        if(round($noeud->getTotalVci(), 2) > round($noeud->getVolumeVciMax(), 2)) {
            array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $noeud->getHash())), 'log' => $noeud->getLibelleWithAppellation(), 'info' => "Trop de vci déclaré, maximum pour ".(($noeud instanceof DRRecolteCepage) ? " ce cépage " : " cette appellation ").sprintf("%.2f", $noeud->getVolumeVciMax())." hl"));
            return;
        }
    }

    protected function checkNoeudRecapitulatifVentes($noeud, &$validLogErreur, &$validLogVigilance) {
        if(!$noeud->hasRecapitulatifVente()) {
            return;
        }

        $appellation = $noeud->getAppellation();
        $lieu = $noeud->getLieu();

        $has_no_complete = $noeud->hasNoCompleteRecapitulatifVente();

        //Vérifie que le récap des ventes a commencé a être saisi
        if ($has_no_complete) {
            array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_recap_vente_non_saisie')));
        }

        //Vérifie que tous les dont_dplc, dont_vci et superficie dans le recapitulatif des ventes est rempli
        if (!$has_no_complete && !$noeud->hasCompleteRecapitulatifVente()) {
                array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => "Dans le récapitulatif des ventes vous n'avez pas complété toutes les superficies et/ou tous les volumes en dépassement et/ou tous les volumes de vci"));
        }

        if (!$has_no_complete && !$noeud->isValidRecapitulatifVente()) {
            array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_recap_vente_invalide')));
            return;
        }

        $recap_is_ok = true;

        if(!$has_no_complete && round($noeud->getTotalDontDplcVendus(),2) > round($noeud->getDontDplcVendusMax(), 2)) {

            array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_recap_vente_dontdplc_trop_eleve')));
            return;
        }

        if(!$has_no_complete && round($noeud->getTotalDontVciVendus(), 2) > round($noeud->getDontVciVendusMax(), 2)) {

            array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => "Dans le récapitulatif des ventes, la somme des volumes en \"dont vci\" des acheteurs ne peut pas être supérieure au \"volume de vci\" attribuable aux acheteurs"));
            return;
        }

        $entierementReparti = true;

        if(!$has_no_complete && round($noeud->getTotalSuperficieRecapitulatifVente(), 2) < round($noeud->getTotalSuperficieVendus(), 2)) {
            array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => "Dans le récapitulatif des ventes, la superficie n'a pas été entièrement reparti chez les acheteurs"));
            $entierementReparti = false;
        }

        if(!$has_no_complete && round($noeud->getTotalDontVciRecapitulatifVente(), 2) < round($noeud->getDontVciVendusMin(), 2)) {
            array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => "Dans le récapitulatif des ventes, le vci n'a pas été entièrement reparti chez les acheteurs"));
            $entierementReparti = false;
        }

        if(!$has_no_complete && round($noeud->getTotalDontDplcRecapitulatifVente(), 2) < round($noeud->getDontDplcVendusMin(), 2)) {
            array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => "Dans le récapitulatif des ventes, le dplc n'a pas été entièrement reparti chez les acheteurs"));
            $entierementReparti = false;
        }

        if(!$entierementReparti) {
            return;
        }

        //Vérifie que chacun des dont dplc saisie dans le récaptitulatif des ventes est inférieur au volume déclaré
        foreach($noeud->acheteurs as $type => $acheteurs) {
            foreach($acheteurs as $cvi => $acheteur) {
                $volume = round($noeud->getVolumeAcheteur($cvi, $type), 2);
                $libelle = $noeud->getLibelleWithAppellation() . ", " . $acheteur->nom . ' (' . $acheteur->type_acheteur. ')';

                if($acheteur->dontdplc > $volume) {
                    array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $libelle, 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_recap_vente_dontdplc_superieur_volume')));
                        $recap_is_ok = false;
                        continue;
                }

                if($acheteur->dontvci > $volume) {
                    array_push($validLogErreur, array('url' => $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $libelle, 'info' => "Dans le récapitulatif des ventes, le volume en \"dont vci\" d'un acheteur doit être inférieur à son volume vendu"));
                        $recap_is_ok = false;
                        continue;
                }
            }
        }

        if(!$recap_is_ok) {
            return;
        }

        if($noeud->getLies() > $noeud->getLiesMax()) {

            return;
        }

        if($noeud->canCalculVolumeRevendiqueSurPlace() && $noeud->getVolumeRevendiqueCaveParticuliere() < 0) {
            array_push($validLogErreur, array('url'=> $this->generateUrl('dr_recolte_recapitulatif', array('id' => $this->_id, 'hash' => $lieu->getHash()))."#form", 'log' => $noeud->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_recap_vente_revendique_sur_place_negatif')));
        }
    }

    protected function checkNoeudRecapitulatif($noeud, &$validLogErreur, &$validLogVigilance) {
        if(!$noeud->hasRecapitulatif()) {
            return;
        }

        $appellation = $noeud->getAppellation();
        $lieu = $noeud->getLieu();

        // Verifie que les lies sont inférieur au volume sur place
        if(!$noeud->getLiesMax() && $noeud->getLies() > 0) {
            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $lieu->getHash())), 'url'=> $this->generateUrl('dr_recolte_recapitulatif', $this), 'log' => $noeud->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_usages_industriels_pas_volume_sur_place')));

        } elseif($noeud->getLies() > $noeud->getLiesMax()) {
            array_push($validLogErreur, array("url" => $this->generateUrl('dr_recolte_noeud', array('id' => $this->_id, 'hash' => $lieu->getHash())), 'url'=> $this->generateUrl('dr_recolte_recapitulatif', $this), 'log' => $noeud->getLibelleWithAppellation(), 'info' => acCouchdbManager::getClient('Messages')->getMessage('err_log_usages_industriels_superieur_volume_sur_place')));
        }
    }

    public function hasVolumeSurPlace() {
        foreach ($this->recolte->getAppellations() as $appellation) {
            if(($appellation->getVolumeRevendiqueCaveParticuliere() !== null) && ($appellation->getVolumeRevendiqueCaveParticuliere())){
                return true;
            }
        }
        return false;
    }

    public function getPremiereModificationDr() {
        if(!$this->utilisateurs_document->getPremiereModification()) {

            return null;
        }

        preg_match("/^(\d+)\/(\d+)\/(\d+)$/", $this->utilisateurs_document->getPremiereModification(), $matches);

        return $matches[3]."-".$matches[2]."-".$matches[1];
    }

    public function addEdition($id_user, $date) {
        return $this->utilisateurs_document->addEdition($id_user, $date);
    }

    public function addValidation($id_user, $date) {
        return $this->utilisateurs_document->addValidation($id_user, $date);
    }

    public function getLastEdition() {
        return $this->utilisateurs_document->getLastEdition();
    }

    public function getLastValidation() {
        return $this->utilisateurs_document->getLastValidation();
    }

    public function removeValidation() {
       return $this->utilisateurs_document->removeValidation();
    }

    public function getEtablissementObject() {

        return $this->getEtablissement();
    }

    public function getEtablissement() {
        return EtablissementClient::getInstance()->find($this->cvi);
    }

    public function getExploitant()
    {
        $etab = $this->getEtablissement();
        $societe = $etab->getSociete();

        foreach ($societe->getContacts()->toArray() as $id => $c) {
            $compte = CompteClient::getInstance()->find($id);
            if ($compte && $compte->getFonction() === 'Exploitant') {
                return $compte;
            }
        }

        return $this->getEtablissement()->exploitant;
    }

    public function storeDeclarant() {
        $this->identifiant = $this->cvi;
        $this->declarant_document->storeDeclarant();

        $etablissement = $this->getEtablissement();
        $exploitant = $this->getExploitant();

        if($etablissement->_exist('declaration_commune')) {
            $this->declaration_commune = $etablissement->declaration_commune;
        } else {
            $this->declaration_commune = $etablissement->commune;
        }

        if($etablissement->_exist('declaration_insee')) {
            $this->declaration_insee = $etablissement->declaration_insee;
        } elseif($etablissement->insee) {
            $this->declaration_insee = $etablissement->insee;
        } else {
            $this->declaration_insee = substr($etablissement->cvi, 0, 5);
        }

        if(!$this->declarant->email) {
            $this->declarant->email = $etablissement->getEmailTeledeclaration();
        }

        $this->declarant->exploitant->sexe = $exploitant->civilite;
        $this->declarant->exploitant->nom = $exploitant->nom;
        $this->declarant->exploitant->adresse = $exploitant->adresse;
        $this->declarant->exploitant->code_postal = $exploitant->code_postal;
        $this->declarant->exploitant->commune = $exploitant->commune;
        $this->declarant->exploitant->telephone = $exploitant->telephone;
    }

    public function hasDateDepotMairie() {
        return $this->exist('date_depot_mairie');
    }

    public function getDateDepotMairieFr() {
       return Date::francizeDate($this->date_depot_mairie);
    }

    public function setDepotmairie($date_iso) {
        if($this->modifiee == $this->validee){
            $this->modifiee = $date_iso;
        }
        $this->validee = $date_iso;
        $this->add('date_depot_mairie',$date_iso);
    }

    public function getDateValidationFr() {
        return $this->getDateFromUtilisateurs('validation');
    }

    public function getDateEditionFr() {
       return $this->getDateFromUtilisateurs('edition');
    }

    public function getValidateurCompteId() {
        if(!$this->exist("utilisateurs")) {
            return null;
        }

        foreach($this->utilisateurs->validation as $compte_id) {

            return $compte_id;
        }

        return null;
    }

    private function getDateFromUtilisateurs($editOrValid)
    {
        $date = date('Y_m-d');
        if($this->exist('utilisateurs') && $this->utilisateurs->exist($editOrValid)){
            $node = $this->utilisateurs->$editOrValid->toSimpleFields();
            if(count($node)){
                $date = $node[key($node)];
            }
        }
       return Date::francizeDate($date);
    }

    public function hasAutorisation($autorisation) {


        return $this->exist('autorisations') &&
               $this->autorisations->exist($autorisation) &&
               $this->autorisations->get($autorisation);
    }

    public function getDRMEdiProduitRows(DRMGenerateCSV $drmGenerateCSV){
      $lignesEdi = "";
      foreach ($this->getProduits() as $hashProduit => $produit) {
        if(preg_match('/cepage_RB/', $produit->getKey())) {
            continue;
        }
        if(!$produit->getTotalCaveParticuliere()) {
            continue;
        }
        if($drmGenerateCSV->isProduitDetailWithLieuDit($produit) && $produit->getConfig()->hasLieuEditable()) {
            foreach($produit->detail as $detail) {
                $lignesEdi.= $drmGenerateCSV->createRowStockNullProduit($detail);
            }
        } else {
            $lignesEdi.= $drmGenerateCSV->createRowStockNullProduit($produit);
        }
      }
        $recap = DRClient::getInstance()->getTotauxByAppellationsRecap($this);

       if($this->recolte->getLiesTotal()) {
          $lignesEdi.= $drmGenerateCSV->createRowStockNullProduit("Lies et Bourbes");
       }

       if($this->recolte->getSurPlaceRebeches()) {
           $lignesEdi.= $drmGenerateCSV->createRowStockNullProduit("Rebêches");
       }

       $dplcRouge = 0;
       $dplcBlanc = 0;

       foreach($recap as $key => $item) {
           $dplcRouge = $item->dplc_sur_place_rouge;
           $dplcBlanc = $item->dplc_sur_place_blanc;
        }

      if($dplcRouge) {
        $lignesEdi.= $drmGenerateCSV->createRowStockNullProduit("DRA/DPLC Rouge");
      }
      if($dplcBlanc) {
        $lignesEdi.= $drmGenerateCSV->createRowStockNullProduit("DRA/DPLC Blanc");
      }
      if($this->exist('recolte/certification/genre/appellation_ALSACEBLANC') && $this->get('recolte/certification/genre/appellation_ALSACEBLANC')->getVciCaveParticuliere()) {
          $lignesEdi.= $drmGenerateCSV->createRowStockNullProduit("VCI Alsace blanc");
      }

      if($this->exist('recolte/certification/genre/appellation_CREMANT') && $this->get('recolte/certification/genre/appellation_CREMANT')->getVciCaveParticuliere()) {
          $lignesEdi.= $drmGenerateCSV->createRowStockNullProduit("VCI Crémant d'Alsace");
      }

      return $lignesEdi;
    }

    public function getDRMEdiMouvementRows(DRMGenerateCSV $drmGenerateCSV){
     $lignesEdi = "";
     $volumeRevendiqueAlsaceRose = 0;
     $volumeRevendiqueAlsaceRoseMout = 0;
     $volumeRevendiqueAlsaceBlanc = null;
     $volumeRevendiqueAlsaceBlancMout = 0;
     foreach ($this->getProduits()as $hashProduit => $produit) {
           $noeud = $produit;

           if(preg_match('/cepage_RB/', $produit->getCepage()->getKey())) {
               continue;
           }
           if(is_null($volumeRevendiqueAlsaceBlanc) && $produit->getAppellation()->getKey() == "appellation_CREMANT") {
               $volumeRevendiqueAlsaceBlanc = $produit->getLieu()->getVolumeRevendiqueCaveParticuliere();
               $volumeRevendiqueAlsaceBlancMout = $produit->getLieu()->getTotalVolumeAcheteurs('mouts');
           }
           if($produit->getAppellation()->getKey() == "appellation_CREMANT" && $produit->getCepage()->getKey() == "cepage_PN") {
               $volumeRevendiqueAlsaceRose += $produit->getVolumeRevendiqueCaveParticuliere();
               $volumeRevendiqueAlsaceBlanc -= $produit->getVolumeRevendiqueCaveParticuliere();
               $volumeRevendiqueAlsaceRoseMout += $produit->getTotalVolumeAcheteurs('mouts');
               $volumeRevendiqueAlsaceBlancMout -= $produit->getTotalVolumeAcheteurs('mouts');
           }
           if($produit->getAppellation()->getKey() == "appellation_CREMANT") {
               continue;
           }
           if(in_array($produit->getCepage()->getConfig()->getAppellation()->getKey(), array('PINOTNOIR', 'PINOTNOIRROUGE'))) {
               $noeud = $produit->getLieu();
           }

           if(!$noeud->getVolumeRevendiqueCaveParticuliere() && !($noeud->getTotalVolumeAcheteurs('mouts'))) {
               continue;
           }
           if($drmGenerateCSV->isProduitDetailWithLieuDit($produit) && $produit->getCepage()->getConfig()->hasLieuEditable()) {
               foreach($produit->detail as $detail) {
                    if(!$detail->getVolumeRevendiqueCaveParticuliere()) {
                        continue;
                    }
                   $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail($detail, "entrees", "recolte", $detail->getVolumeRevendiqueCaveParticuliere());
                }
           } else {
               $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail($produit, "entrees", "recolte", $noeud->getVolumeRevendiqueCaveParticuliere());
           }
           if($noeud->getTotalVolumeAcheteurs('mouts')) {
               $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail($produit, "entrees", "recolte", $noeud->getTotalVolumeAcheteurs('mouts'));
               $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail($produit, "sorties", "vrac", $noeud->getTotalVolumeAcheteurs('mouts'));
           }
     }

     if($volumeRevendiqueAlsaceBlanc > 0) {
          $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("AOC Crémant d'Alsace Blanc", "entrees", "recolte", $volumeRevendiqueAlsaceBlanc);
     }
     if($volumeRevendiqueAlsaceBlancMout > 0) {
         $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("AOC Crémant d'Alsace Blanc", "entrees", "recolte", $volumeRevendiqueAlsaceBlancMout);
         $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("AOC Crémant d'Alsace Blanc", "sorties", "vrac", $volumeRevendiqueAlsaceBlancMout);
     }
     if($volumeRevendiqueAlsaceRose > 0) {
          $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("AOC Crémant d'Alsace Rosé", "entrees", "recolte", $volumeRevendiqueAlsaceRose);
     }
     if($volumeRevendiqueAlsaceRoseMout > 0) {
         $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("AOC Crémant d'Alsace Rosé", "entrees", "recolte", $volumeRevendiqueAlsaceRoseMout);
         $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("AOC Crémant d'Alsace Rosé", "sorties", "vrac", $volumeRevendiqueAlsaceRoseMout);
     }

      $recap = DRClient::getInstance()->getTotauxByAppellationsRecap($this);

       if($this->recolte->getLiesTotal()) {
          $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("Lies et Bourbes", "entrees", "recolte", $this->recolte->getLiesTotal());
       }

       if($this->recolte->getSurPlaceRebeches()) {
           $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("Rebêches ", "entrees", "recolte", $this->recolte->getSurPlaceRebeches());
       }

        $dplcRouge = 0;
        $dplcBlanc = 0;

        foreach($recap as $key => $item) {
            $dplcRouge += $item->dplc_sur_place_rouge;
            $dplcBlanc += $item->dplc_sur_place_blanc;
        }

      if($dplcRouge) {
        $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("DRA/DPLC Rouge", "entrees", "recolte", $dplcRouge);
      }
      if($dplcBlanc) {
        $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("DRA/DPLC Blanc", "entrees", "recolte", $dplcBlanc);
      }

      if($this->exist('recolte/certification/genre/appellation_ALSACEBLANC') && $this->get('recolte/certification/genre/appellation_ALSACEBLANC')->getVciCaveParticuliere()) {
          $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("VCI Alsace blanc", "entrees", "recolte", $this->get('recolte/certification/genre/appellation_ALSACEBLANC')->getVciCaveParticuliere());
      }

      if($this->exist('recolte/certification/genre/appellation_CREMANT') && $this->get('recolte/certification/genre/appellation_CREMANT')->getVciCaveParticuliere()) {
          $lignesEdi.= $drmGenerateCSV->createRowMouvementProduitDetail("VCI Crémant d'Alsace", "entrees", "recolte", $this->get('recolte/certification/genre/appellation_CREMANT')->getVciCaveParticuliere());
      }

      return $lignesEdi;
    }

    public function hasAppellationsAvecVtsgn() {

        return count($this->getAppellationsAvecVtsgn()) >= count($this->getConfigAppellationsAvecVtsgn());
    }

    public function getAppellationsAvecVtsgn() {

        return $this->recolte->getAppellationsAvecVtsgn();
    }

    public function getConfigAppellationsAvecVtsgn() {

        return DRClient::getInstance()->getConfigAppellationsAvecVtsgn($this->getConfig());
    }


    public function getFamilleCalculee() {
        if(is_null($this->_get('famille_calculee'))) {
            $this->famille_calculee = $this->calculFamille();
        }

        return $this->_get('famille_calculee');
    }

    public function calculFamille() {
        $totalCaveParticuliere = $this->getTotalCaveParticuliere();
        $totalNegoce = $this->recolte->getTotalVolumeAcheteurs('negoces|mouts');
        $totalCooperative = $this->recolte->getTotalVolumeAcheteurs('cooperatives');

        if($totalCaveParticuliere > 0 && $totalNegoce > 0 && $totalCooperative > 0) {

            return 'CAVE_PARTICULIERE_ET_APPORTEUR_COOP_ET_NEGOCE';
        }

        if($totalCaveParticuliere > 0 && $totalNegoce > 0) {

            return 'CAVE_PARTICULIERE_ET_APPORTEUR_NEGOCE';
        }

        if($totalCaveParticuliere > 0 && $totalCooperative > 0) {

            return 'CAVE_PARTICULIERE_ET_APPORTEUR_COOP';
        }

        if($totalCaveParticuliere > 0) {

            return 'CAVE_PARTICULIERE_TOTAL';
        }

        if($totalNegoce > 0 && $totalCooperative > 0) {

            return 'APPORTEUR_COOP_ET_NEGOCE';
        }

        if($totalNegoce > 0 ) {

            return 'APPORTEUR_NEGOCE_TOTAL';
        }

        if($totalCooperative > 0 ) {

            return 'APPORTEUR_COOP_TOTAL';
        }

        return 'SANS_VOLUME';
    }

    public function getRecapProduitsStockage() {
        $recap = array();
        foreach($this->getProduits() as $produit) {
            if(!$produit->getConfig()->hasTotalCepage() && $produit->getAppellation()->getConfig()->existRendement()) {
                $produit = $produit->getParent()->getParent()->getParent();
            }
            if(!$produit->getVolumeRevendiqueCaveParticuliere()) {
                continue;
            }
            $key = $produit->getHash();

            if(isset($recap[$key])) {
                continue;
            }
            $recapProduit = new stdClass();
            $recapProduit->produit_hash = $produit->getHash();
            $recapProduit->libelle = $produit->getLibelleComplet();
            $recapProduit->denominationComplementaire = null;
            $recapProduit->libelle_html = $produit->getLibelleComplet();
            $recapProduit->volume_revendique = $produit->getVolumeRevendiqueCaveParticuliere();
            $recap[$key] = $recapProduit;
        }

        $recapSorted = array();

        foreach($this->getDocument()->getConfiguration()->getProduits() as $hashProduit => $child) {
            if(!$child->hasTotalCepage()) {
                $hashProduit = $child->getAppellation()->getHash();
            }
            $hashProduit = HashMapper::inverse($hashProduit);
            foreach(array_keys($recap) as $hash) {
                if(strpos($hash, $hashProduit) === false) {
                    continue;
                }
                $recapSorted[$hash] = $recap[$hash];
                unset($recap[$hash]);
            }
        }

        return $recapSorted;
    }

    public function needStockageRepartition() {

        return count($this->stockage) || $this->hasVolumeSurPlace();
    }
}
