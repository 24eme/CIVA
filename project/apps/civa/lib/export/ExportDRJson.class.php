<?php

class ExportDRJson
{
    const ROOT_NODE = "declarationsRecolteProductionRecoltants";
    const APPORT_NODE = "declarationProduitsRecoltes";
    const SITE_NODE = "declarationVolumesObtenusParSite";

    public $PRODUITS_APPORTEUR_NODE = "apports";
    public $NUMERO_APPORTEUR = "numeroCVIApporteur";

    protected $dr;
    protected $raw;
    protected $xml;

    public function __construct(DR $declaration)
    {
        $this->dr = $declaration;
        $this->xml = (new ExportDRXml($declaration, null))->getXml();
    }

    public function isValide()
    {
        return $this->dr->isValideeTiers();
    }

    public function export()
    {
        if(!count($this->raw[self::APPORT_NODE]['produitsRecoltes'])) {
            return null;
        }
        $json = json_encode($this->raw);

        if (json_last_error() !== JSON_ERROR_NONE) {
            echo json_last_error_msg();
            return false;
        }

        return $json.PHP_EOL;
    }

    public function build()
    {
        $root = $this->getRootInfos();
        $root[self::APPORT_NODE]['produitsRecoltes'] = $this->getProduits();
        $sites = $this->getSites($root[self::APPORT_NODE]['produitsRecoltes']);
        if(count($sites)) {
            $root[self::SITE_NODE]['sites'] = $sites;
        }
        $this->raw = $root;
    }

    public function getRootInfos()
    {
        $infos = [
            'campagne' => $this->dr->campagne.'-'.($this->dr->campagne + 1),
            'numeroCVIRecoltant' => $this->dr->declarant->cvi,
            'dateDepot' => DateTimeImmutable::createFromFormat('Y-m-d', $this->dr->validee)
                                            ->format('d/m/Y 00:00:00'),
            self::APPORT_NODE => ['produitsRecoltes' => []],
            //self::SITE_NODE => ['sites' => []]
        ];

        // Même codes que pour la SV : ER, RV, AU
        // N'existe pas dans le schéma de la DR
        if ($this->dr->exist('motif_modification') && $this->dr->motif_modification) {
            $motif = ['code' => $this->dr->motif_modification->motif];

            if ($motif['code'] === SV::SV_MOTIF_MODIFICATION_AUTRE) {
                $motif['libelleAutre'] = $this->dr->motif_modification->libelle;
            }

            $infos['motifModification'] = $motif;
        }

        return $infos;
    }

    public function getProduits()
    {
        $produits = [];

        $correspondanceNumLigneJson = [
            "L5" => "recolteTotale",
            "L9" => "conserveCaveParticuliereExploitant",
            "L10" => "volEnVinification",
            "L12" => "volNonVinifie",
            "L13" => "VolMcMcrObtenu",
            //"L15" => "volMoutApteAOP",
            "L15" => "volVinRevendicableOuCommercialisable",
            "L16" => "volDRAOuLiesSoutirees",
            "L17" => "volEauEliminee",
            "L18" => "VSI",
            "L19" => "VCI",
        ];

        foreach($this->xml as $xmlCol) {
            $produit = [];
            $produit["typeRecoltant"] = "EX"; // Y a t'il des bailleurs vinificateurs ? (code BV)
            $produit["codeProduit"] = $xmlCol["L1"];
            $produit["zoneRecolte"] = $xmlCol["L3"];
            $produit["mentionValorisante"] = isset($xmlCol["mentionVal"]) ? $xmlCol["mentionVal"] : "";
            $produit["superficieRecolte"] = number_format(round($xmlCol["L4"] / 100, 4), 4, ".", "");
            if(isset($xmlCol['motifSurfZero']) && $xmlCol['motifSurfZero']) {
                $produit['motifAbsenceRecolte'] = ['codeAbsenceRecolte' => in_array($xmlCol['motifSurfZero'], ['PC', 'PS', 'IN', 'OG', 'AU']) ? $xmlCol['motifSurfZero'] : 'AU'];
                if ($produit['motifAbsenceRecolte']['codeAbsenceRecolte'] == 'AU') {
                    $produit['motifAbsenceRecolte']['motifAutreAbsenceRecolte'] = $xmlCol['motifSurfZero'];
                }
                $produit['recolteTotale'] = number_format(0, 2, ".", "");
                $produits[] = $produit;
                continue;
            }
            foreach($correspondanceNumLigneJson as $xmlKey => $jsonKey) {
                if(round(floatval($xmlCol["exploitant"][$xmlKey]), 2) > 0) {
                    $produit[$jsonKey] = number_format(round($xmlCol["exploitant"][$xmlKey], 2), 2, ".", "");
                }
            }
            foreach($xmlCol["exploitant"] as $xmlLigneKey => $xmlLigneValue) {
                if(preg_match("/^L6_/", $xmlLigneKey)) {
                    $vente = [
                        "numeroEvvDestinataire" => $xmlLigneValue["numCvi"]."",
                        "volObtenuIssuRaisins" => number_format(round($xmlLigneValue["volume"], 2), 2, ".", ""),
                    ];
                    if(isset($xmlLigneValue["numTva"]) && $xmlLigneValue["numTva"]) {
                        unset($vente["numeroEvvDestinataire"]);
                        $vente['destinataireTVA'] = ['numeroDestinataireTVA' => $xmlLigneValue["numTva"]];
                    }
                    $produit["destinationVentesRaisins"][] = $vente;
                }
                if(preg_match("/^L7_/", $xmlLigneKey)) {
                    $vente = [
                        "numeroEvvDestinataire" => $xmlLigneValue["numCvi"]."",
                        "volObtenuIssuMouts" => number_format(round($xmlLigneValue["volume"], 2), 2, ".", ""),
                    ];
                    if(isset($xmlLigneValue["numTva"]) && $xmlLigneValue["numTva"]) {
                        unset($vente["numeroEvvDestinataire"]);
                        $vente['destinataireTVA'] = ['numeroDestinataireTVA' => $xmlLigneValue["numTva"]];
                    }
                    $produit["destinationVentesMouts"][] = $vente;
                }
                if(preg_match("/^L8_/", $xmlLigneKey)) {
                    $vente = [
                        "numeroEvvCaveCoop" => $xmlLigneValue["numCvi"]."",
                        "volObtenuApportRaisins" => number_format(round($xmlLigneValue["volume"], 2), 2, ".", ""),
                    ];
                    $produit["destinationApportsCaveCoop"][] = $vente;
                }
            }

            if (
                isset($xmlCol['colonneAss'])
                && isset($produit["conserveCaveParticuliereExploitant"])
                && $xmlCol['colonneAss']['exploitant']['L5'] > 0
            ) {
                $produitAssocie = [
                    "typeAssociation" => "REB",
                    "codeProduitAssocie" => $xmlCol['colonneAss']['L1'],
                    "recolteTotaleProdAssocie" => number_format(round($xmlCol['colonneAss']['exploitant']['L5'], 2), 2, ".", ""),
                    "conserveCavePartExploitProdAssocie" => number_format(round($xmlCol['colonneAss']['exploitant']['L9'], 2), 2, ".", ""),
                    "volEnVinificationProdAssocie" => number_format(round($xmlCol['colonneAss']['exploitant']['L10'], 2), 2, ".", ""),
                    "volVinRevendicOuCommerciaProdAssocie" => number_format(round($xmlCol['colonneAss']['exploitant']['L14'], 2), 2, ".", ""),
                ];

                /*foreach($xmlCol['colonneAss']["exploitant"] as $xmlColAssLigneKey => $xmlColAssLigneValue) {
                    if(preg_match("/^L8_/", $xmlColAssLigneKey)) {
                        $vente = [
                            "numeroEvvCaveCoop" => $xmlColAssLigneValue["numCvi"]."",
                            "volObtenuApportRaisins" => number_format($xmlColAssLigneValue["volume"], 2, ".", ""),
                        ];
                        $produitAssocie["destinationApportsCaveCoopProdAssocie"][] = $vente;
                    }
                    }*/

                $produit["produitsAssocies"][] = $produitAssocie;
            }

            $produits[$produit["codeProduit"]] = $produit;
        }

        if(array_key_exists("1S001M", $produits) && array_key_exists("produitsAssocies", $produits["1B001MST"])) {
            $ratio = $produits["1S001M"]["conserveCaveParticuliereExploitant"] / $produits["1B001MST"]["conserveCaveParticuliereExploitant"];
            $produits["1S001M"]["produitsAssocies"] = $produits["1B001MST"]["produitsAssocies"];
            $produits["1S001M"]["produitsAssocies"][0]["codeProduitAssocie"] = "4S999B";
            foreach($produits["1S001M"]["produitsAssocies"][0] as $key => $value) {
                if(!is_numeric($value)) {
                    continue;
                }
                $produits["1S001M"]["produitsAssocies"][0][$key] = round($produits["1S001M"]["produitsAssocies"][0][$key] * $ratio, 2);
                $produits["1B001MST"]["produitsAssocies"][0][$key] -= $produits["1S001M"]["produitsAssocies"][0][$key];
                $produits["1S001M"]["produitsAssocies"][0][$key] = number_format($produits["1S001M"]["produitsAssocies"][0][$key], 2, ".", "");
                $produits["1B001MST"]["produitsAssocies"][0][$key] = number_format($produits["1B001MST"]["produitsAssocies"][0][$key], 2, ".", "");
            }
        }
        if(array_key_exists("1B001M", $produits) && array_key_exists("produitsAssocies", $produits["1B001MST"])) {
            $produits["1B001M"]["produitsAssocies"] = $produits["1B001MST"]["produitsAssocies"];
        }

        unset($produits["1B001MST"]);

        return array_values($produits);
    }

    protected function getSites($produits)
    {
        if (count($this->dr->stockage->toArray()) < 2) {
            return $this->getSitesPre2026($produits);
        }

        $sites = [];
        foreach ($this->dr->stockage as $stockage) {
            $site = [];
            $site['codeSite'] = $stockage->numero;
            $site['produits'] = [];
            $sites[$stockage->numero] = $site;
        }

        $recapProduitsStockage = $this->dr->getRecapProduitsStockage();

        if (empty($recapProduitsStockage)) {
            return [];
        }

        foreach ($recapProduitsStockage as $hash => $produit) {
            if (strpos($hash, '/cepage_RB') !== false) {
                continue; // pas les rebêches dans les sites
            }

            $has_volume = $produit->volume_revendique;

            if (! $has_volume) {
                continue;
            }

            $code_produit = $this->dr->get($produit->produit_hash)->getConfig()->code_douane;

            if (! $code_produit) {
                $code_produit = $this->dr->get($produit->produit_hash)->getLieu()->code_douane;
            }

            $mention = $produit->denominationComplementaire;

            foreach ($this->dr->stockage as $id => $lieu) {
                $produitsLieu = $lieu->produits;
                $produitsLieu = (is_array($produitsLieu) === false) ? $produitsLieu->toArray() : $produitsLieu;

                $volume = (array_key_exists($hash, $produitsLieu)) ? number_format($produitsLieu[$hash], 2, ".", "") : "0.00";

                $add = [
                    'codeProduit' => $code_produit,
                    'mentionValorisante' => $mention ?: "",
                    'volumeObtenu' => $volume
                ];

                $sites[$lieu->numero]['produits'][] = $add;
            }
        }

        return array_values($sites);
    }

    protected function getSitesPre2026($produits)
    {
        $etablissement = $this->dr->getEtablissementObject();
        if(count($etablissement->getLieuxStockage()) < 2) {

            return [];
        }

        $lieuPrincipal = $etablissement->getLieuStockagePrincipal();


        $site = [];
        $site['codeSite'] = $lieuPrincipal->numero;
        $site['produits'] = [];

        foreach ($produits as $produit) {
            if(!isset($produit['volVinRevendicableOuCommercialisable']) || !floatval($produit['volVinRevendicableOuCommercialisable'])) {
                continue;
            }
            if(!isset($site['produits'][$produit['codeProduit'].$produit['mentionValorisante']])) {
                $site['produits'][$produit['codeProduit'].$produit['mentionValorisante']] = [
                    'codeProduit' => $produit['codeProduit'],
                    'mentionValorisante' => $produit['mentionValorisante'],
                    'volumeObtenu' => 0,
                ];
            }
            $site['produits'][$produit['codeProduit'].$produit['mentionValorisante']]['volumeObtenu'] += floatval($produit['volVinRevendicableOuCommercialisable']);
        }

        $site['produits'] = array_values($site['produits']);
        foreach($site['produits'] as $key => $produit) {
            $site['produits'][$key]['volumeObtenu'] = number_format($produit['volumeObtenu'], 2, ".", "");
        }

        if(!count($site['produits'])) {
            return [];
        }

        $sites = [$site];

        foreach($etablissement->getLieuxStockage() as $lieuStockage) {
            if($lieuStockage->numero != $site['codeSite']) {
                $addSite = ['codeSite' => $lieuStockage->numero, 'produits' => []];
                foreach($site['produits'] as $produit) {
                    $produit['volumeObtenu'] = number_format(0, 2, ".", "");
                    $addSite['produits'][] = $produit;
                }
                $sites[] = $addSite;
            }
        }

        return $sites;
    }

    public function addHeaders($response)
    {
        $response->setHttpHeader('Content-Type', 'application/json');
        $response->setHttpHeader('Content-Disposition', 'attachment; filename="' . $this->dr->_id . '_douane.json"');
        $response->setHttpHeader('Content-Transfer-Encoding', 'binary');
        $response->setHttpHeader('Pragma', '');
        $response->setHttpHeader('Cache-Control', 'public');
        $response->setHttpHeader('Expires', '0');
    }
}
