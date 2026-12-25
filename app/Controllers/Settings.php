<?php

namespace App\Controllers;

use App\Libraries\Cookies;
use App\Libraries\Telegram;
use App\Libraries\XWatch;
use App\Models\UserModel;

class Settings extends BaseController
{
    public function index()
    {
        $users = new UserModel();
        return view('settings/index', [
            'title'   => '설정',
            'user'    => $users->find(session()->get('user_id')),
            'cookies' => Cookies::all(),
            'auto'    => session()->get('role') === 'admin' ? $this->autoRows() : null,
            'tg'      => Telegram::config((int) session()->get('user_id')),
            'token'   => session()->getFlashdata('xtoken'),
            'devices' => XWatch::devices((int) session()->get('user_id')),
        ]);
    }

    /**
     * Everything that runs by itself, for 설정 > 자동 기능: [key, group, label, about, on, state].
     * The worker's parts, switches of Libraries\Ops.
     */
    private function autoRows(): array
    {
        $uid  = (int) session()->get('user_id');
        $rows = [];
        foreach (\App\Libraries\Ops::status($uid)['parts'] as $p) {
            $rows[] = ['key' => $p['name'], 'group' => $p['group'], 'label' => $p['label'], 'about' => $p['about'], 'on' => $p['on'],
                       'state' => $p['on'] ? '켜짐' : '꺼짐'];
        }
        return $rows;
    }

    /** POST /settings/auto  key, on=0|1 (admin) */
    public function auto()
    {
        if (session()->get('role') !== 'admin') return $this->response->setStatusCode(403)->setJSON(['ok' => false]);
        $key = (string) $this->request->getPost('key');
        $on  = $this->request->getPost('on') === '1';
        if (isset(\App\Libraries\Ops::PARTS[$key])) {
            \App\Libraries\Ops::setSwitch($key, $on);
        } else {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'error' => 'unknown']);
        }
        return $this->response->setJSON(['ok' => true]);
    }

    /** POST /settings/token  name - a key for one more browser of the Chrome extension, shown once */
    public function token()
    {
        [$issued] = XWatch::addDevice((int) session()->get('user_id'), (string) $this->request->getPost('name'));
        return redirect()->to('/settings#ext')->with('xtoken', $issued)->with('flash', '새 브라우저용 키를 발급했습니다. 아래 키를 그 브라우저의 확장 설정에 붙여 넣으세요.');
    }

    /** POST /settings/device/{id}  action=feature (key, on) | name (name) | main | delete - one browser the extension is installed in */
    public function device(int $id)
    {
        $a = (string) $this->request->getPost('action');
        $ok = match ($a) {
            'feature' => XWatch::setDevice((int) session()->get('user_id'), $id, ['features' => [(string) $this->request->getPost('key') => $this->request->getPost('on') === '1']]),
            'name'    => XWatch::setDevice((int) session()->get('user_id'), $id, ['name' => (string) $this->request->getPost('name')]),
            'main'    => XWatch::setDevice((int) session()->get('user_id'), $id, ['main' => true]),
            'delete'  => XWatch::dropDevice((int) session()->get('user_id'), $id),
            default   => false,
        };
        if ($this->request->isAJAX()) return $this->response->setJSON(['ok' => $ok]);
        return redirect()->to('/settings#ext')->with($ok ? 'flash' : 'error', $ok ? ($a === 'delete' ? '키를 지웠습니다. 그 브라우저의 확장은 더 이상 이 서버와 동작하지 않습니다.' : '저장했습니다.') : '실패했습니다.');
    }

    /** POST /settings/telegram  action=token (token=...) | link | test | off */
    public function telegram()
    {
        $uid = (int) session()->get('user_id');
        $err = match ((string) $this->request->getPost('action')) {
            'token' => Telegram::setToken($uid, (string) $this->request->getPost('token')),
            'link'  => Telegram::linkChat($uid),
            'test'  => Telegram::send($uid, 'MV Cut 테스트 알림입니다.'),
            'off'   => (Telegram::forget($uid) ?? null),
            default => '알 수 없는 요청입니다.',
        };
        if ($err) return redirect()->to('/settings#telegram')->with('errors', ['telegram' => $err]);
        $msg = match ((string) $this->request->getPost('action')) {
            'token' => '봇 토큰을 저장했습니다. 텔레그램에서 봇에게 "시작"을 누른 뒤 "채팅 연결"을 누르세요.',
            'link'  => '텔레그램 채팅을 연결하고 확인 메시지를 보냈습니다.',
            'test'  => '테스트 메시지를 보냈습니다.',
            default => '텔레그램 알림을 해제했습니다.',
        };
        return redirect()->to('/settings#telegram')->with('flash', $msg);
    }

    /** POST /settings/account - display name, email, password */
    public function account()
    {
        $users  = new UserModel();
        $userId = (int) session()->get('user_id');
        $user   = $users->find($userId);

        $email       = strtolower(trim((string) $this->request->getPost('email')));
        $newPassword = (string) $this->request->getPost('new_password');
        $changing    = $newPassword !== '' || $email !== $user['email'];

        $rules = ['display_name' => 'required|min_length[2]|max_length[60]', 'email' => 'required|valid_email|max_length[190]'];
        if ($changing) $rules['current_password'] = 'required';
        if ($newPassword !== '') {
            $rules['new_password']         = 'min_length[8]|max_length[200]';
            $rules['new_password_confirm'] = 'matches[new_password]';
        }
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        if ($changing && ! password_verify((string) $this->request->getPost('current_password'), $user['password_hash'])) {
            return redirect()->back()->withInput()->with('errors', ['current_password' => '현재 비밀번호가 올바르지 않습니다.']);
        }
        if ($email !== $user['email'] && $users->where('email', $email)->where('id !=', $userId)->first()) {
            return redirect()->back()->withInput()->with('errors', ['email' => '이미 사용 중인 이메일입니다.']);
        }

        $data = ['display_name' => trim((string) $this->request->getPost('display_name')), 'email' => $email];
        if ($newPassword !== '') $data['password_hash'] = UserModel::hash($newPassword);
        $users->update($userId, $data);
        session()->set('display_name', $data['display_name']);
        return redirect()->to('/settings')->with('flash', '계정 정보를 저장했습니다.');
    }

    /** POST /settings/cookies/{platform} - store an exported cookies.txt */
    public function uploadCookie(string $platform)
    {
        if (! Cookies::known($platform)) return redirect()->to('/settings')->with('errors', ['cookie' => '알 수 없는 플랫폼입니다.']);
        $file = $this->request->getFile('cookies');
        if (! $file || ! $file->isValid()) {
            return redirect()->to('/settings')->with('errors', ['cookie' => '파일을 읽지 못했습니다. ' . ($file ? $file->getErrorString() : '')]);
        }
        if ($file->getSize() > 256 * 1024) {
            return redirect()->to('/settings')->with('errors', ['cookie' => '쿠키 파일이 너무 큽니다(최대 256KB).']);
        }
        $raw = (string) file_get_contents($file->getTempName());
        if ($err = Cookies::save($platform, $raw)) {
            return redirect()->to('/settings')->with('errors', ['cookie' => $err]);
        }
        return redirect()->to('/settings')->with('flash', Cookies::PLATFORMS[$platform]['label'] . ' 쿠키를 등록했습니다.');
    }

    /** POST /settings/cookies/{platform}/delete */
    public function deleteCookie(string $platform)
    {
        if (! Cookies::known($platform)) return redirect()->to('/settings');
        Cookies::delete($platform);
        return redirect()->to('/settings')->with('flash', Cookies::PLATFORMS[$platform]['label'] . ' 쿠키를 삭제했습니다.');
    }
}
