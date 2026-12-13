<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     0.2.9
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App\Controller;

use Cake\Controller\Controller;
use Cake\View\JsonView;

use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;

use Cake\Event\EventInterface;

/**
 * Application Controller
 *
 * Add your application-wide methods in the class below, your controllers
 * will inherit them.
 *
 * @link https://book.cakephp.org/5/en/controllers.html#the-app-controller
 */
class AppController extends Controller
{
    /**
     * Initialization hook method.
     *
     * Use this method to add common initialization code like loading components.
     *
     * e.g. `$this->loadComponent('FormProtection');`
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        
         //Load the Config file we originally always had loaded
        Configure::load('RadiusDesk','default');

        $this->loadComponent('Flash');
        
        // Add this line to check authentication result and lock your site
        $this->loadComponent('Authentication.Authentication');
        $this->loadComponent('Aa');
        /*
         * Enable the following component for recommended CakePHP form protection settings.
         * see https://book.cakephp.org/5/en/controllers/components/form-protection.html
         */
        //$this->loadComponent('FormProtection');
    }
    
    public function viewClasses(): array
    {
        return [JsonView::class];
    }
    
    protected function _ap_right_check(){

        $user = $this->Aa->user_for_token_with_cloud($this);
        if(!$user){   //If not a valid user
            throw new \Cake\Http\Exception\ForbiddenException();
            return;
        }
        
        //--If the user does not have a role on the selected cloud_id simply return
        if(!$user['role']){
            throw new \Cake\Http\Exception\ForbiddenException();
            return;
        }
       
        $rbaAllowed = $this->Aa->checkRbaAccess($user);
        
        if (!$rbaAllowed) {
            return $this->Aa->denyRbaAccess();
        }       
        return $rbaAllowed;
    }
    
    //Dec 2026 -- Check that every record (by id) belongs to the cloud of the request.
    //$cloudPath is the association whose cloud_id counts (e.g. 'Realms' for a RealmVlan, 'Aps.ApProfiles' for an IperfTest) or null for the model's own cloud_id.
    //Sets a failure reply and returns false when one of them does not.
    protected function _in_cloud($model, $ids, $cloudPath = null){

        $cloud_id = $this->request->getData('cloud_id') ?? $this->request->getQuery('cloud_id') ?? $this->request->getQuery('settings_cloud_id');
        $ids      = array_values(array_unique(array_filter((array)$ids, function($i){ return ($i !== null)&&($i !== ''); })));
        if(count($ids) == 0){
            return true;
        }
        $ok = false;
        if($cloud_id){
            $table  = $this->fetchTable($model);
            $query  = $table->find()->where([$model.'.id IN' => $ids]);
            $field  = $model.'.cloud_id';
            if($cloudPath){ //e.g. 'Meshes' or 'Aps.ApProfiles' (the last one holds the cloud_id)
                $query->contain([$cloudPath]);
                $parts = explode('.',$cloudPath);
                $field = end($parts).'.cloud_id';
            }
            $ok = ($query->where([$field => $cloud_id])->count() == count($ids));
        }
        if(!$ok){
            $this->set([
                'success' => false,
                'message' => __('Not enough rights for action')
            ]);
            $this->viewBuilder()->setOption('serialize', true);
        }
        return $ok;
    }

    public function beforeRender(EventInterface $event)
    {
        parent::beforeRender($event);

        if ($this->request->is('json')) {
            $this->viewBuilder()->setOption('serialize', true);
        }
    }
}
