<?php
/** 
 * Edited by G-edit.
 * User: dirkvanderwalt
 * Date: 08-AUG-2026
 * Time: 00:00
 */
namespace App\Controller;
use App\Controller\AppController;

use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;

use Cake\Utility\Inflector;

use App\Model\Table\RealmPasspointProfilesTable;
use App\Model\Table\RealmPasspointNaiRealmsTable;
use App\Model\Table\RealmPasspointRcoisTable;

class RealmPasspointProfilesController extends AppController{
  
    protected $main_model   = 'RealmPasspointProfiles';
    
    protected RealmPasspointProfilesTable $RealmPasspointProfiles;
    protected RealmPasspointNaiRealmsTable $RealmPasspointNaiRealms;
    protected RealmPasspointRcoisTable $RealmPasspointRcois;
  
    public function initialize():void{  
        parent::initialize();
        $this->RealmPasspointProfiles     = $this->fetchTable('RealmPasspointProfiles');
        $this->RealmPasspointNaiRealms    = $this->fetchTable('RealmPasspointNaiRealms');
        $this->RealmPasspointRcois        = $this->fetchTable('RealmPasspointRcois');               
        $this->loadComponent('JsonErrors');     
    }
    
    public function view(){    
        $user = $this->_ap_right_check();
        if (!$user) {
            return;
        }
        
        $req_q      = $this->request->getQuery(); //q_data is the query data
        
        $realm_id   = $req_q['realm_id'] ?? 0;
        if(!$this->_in_cloud('Realms',[$realm_id])){
            return;
        }
        
        $entity = $this->{$this->main_model}->find()
            ->where(['RealmPasspointProfiles.realm_id' => $realm_id])
            ->contain(['RealmPasspointNaiRealms','RealmPasspointRcois'])
            ->first();
            
        $data   = [];
        if($entity){
            $data = $entity;
        }                
        $this->set([
            'data'      => $data,
            'success'   => true
        ]);
        $this->viewBuilder()->setOption('serialize', true); 
    } 
    
    public function save(){
        $user = $this->_ap_right_check();
        if (!$user) {
            return;
        }
       
        if ($this->request->is('post')) {         
        	$req_d	    = $this->request->getData();
        	$realm_id   = $req_d['realm_id'] ?? 0;
        	if(!$this->_in_cloud('Realms',[$realm_id])){
        	    return;
        	}
        	
        	//Validate the RCOIs first: 3 to 15 octets in hex (as hostapd's roaming_consortium takes them)
        	foreach(preg_grep('/^rcoi_id_(add|edit)_\d+$/', array_keys($req_d)) as $key){
        	    if(!preg_match('/^([0-9a-fA-F]{2}){3,15}$/', (string)$req_d[$key])){
        	        $this->JsonErrors->errorMessage(__('An RCOI ID must be 3 to 15 octets in hexadecimal (e.g. 5A03BA)'));
        	        $this->viewBuilder()->setOption('serialize', true);
        	        return;
        	    }
        	}
        	
        	//All or nothing: the profile, its NAI realms and its RCOIs
        	$entity  = null;
        	$failure = false;
        	$conn    = $this->{$this->main_model}->getConnection();
        	$saved   = $conn->transactional(function() use ($req_d, $realm_id, &$entity, &$failure){
            	$entity = $this->{$this->main_model}->find()->where(['RealmPasspointProfiles.realm_id' => $realm_id])->first();
            	if($entity){      	
            	    $items = ['RealmPasspointNaiRealms','RealmPasspointRcois'];
                    foreach ($items as $item) {
                        $this->{"$item"}->deleteAll(["realm_passpoint_profile_id" =>$entity->id]);
                    }     	
            	    $this->{$this->main_model}->patchEntity($entity, $req_d);    	           	
            	}else{       	
            	    $entity = $this->{$this->main_model}->newEntity($req_d);       	
            	}
            	if (!$this->{$this->main_model}->save($entity)) {
            	    $failure = 'profile';
            	    return false;
            	}
            	if(!$this->_add_new_data($req_d, $entity)){
            	    $failure = 'items';
            	    return false;
            	}
            	return true;
        	});
        	
        	if($saved){
        	    $this->set([
                    'success' => true
                ]);
        	}elseif($failure == 'items'){
        	    $message = __('Domain item could not be created');
                $this->JsonErrors->errorMessage($message);
        	}else{
        	    $message = __('Could not update item');
                $this->JsonErrors->entityErros($entity,$message);
        	}       	
        }
        $this->viewBuilder()->setOption('serialize', true);  
    }
    
     private function _add_new_data($add_data, $entity){
            $bool_flag  = true;
            $new_id     = $entity->id;
            $filtered_data = preg_grep('/^(nai_realm_add_|nai_realm_edit_)\d+$/', array_keys($add_data));
            foreach ($filtered_data as $key){
            	preg_match('/^nai_realm_(add|edit)_(\d+)$/',$key, $matches);
                $nai_realm_data = [
                    'realm_passpoint_profile_id'  => $new_id,
                    'name'                  => $add_data['nai_realm_'.$matches[1].'_'.$matches[2]]
                ];
                $entPpNaiRealm  = $this->RealmPasspointNaiRealms->newEntity($nai_realm_data); //Create a new entity
                $bool_flag      = $this->RealmPasspointNaiRealms->save($entPpNaiRealm) and $bool_flag; //Save this entity
                if(!$bool_flag){
                    break;
                }
            }
            $filtered_data = preg_grep('/^(rcoi_name_add_|rcoi_name_edit_)\d+$/', array_keys($add_data));
            foreach ($filtered_data as $key){
            
                preg_match('/^rcoi_name_(add|edit)_(\d+)$/',$key, $matches);                         
                $rcoi_data = [
                    'realm_passpoint_profile_id'  => $new_id,
                    'name'                  => $add_data[$key],
                    'rcoi_id'               => $add_data['rcoi_id_'.$matches[1].'_'.$matches[2]]
                ];
                $entPpRcoi  = $this->RealmPasspointRcois->newEntity($rcoi_data); //Create a new entity
                $bool_flag  = $this->RealmPasspointRcois->save($entPpRcoi) and $bool_flag; //Save this entity
                if(!$bool_flag){
                    break;
                }
            }
            return $bool_flag;
    }
  
}
