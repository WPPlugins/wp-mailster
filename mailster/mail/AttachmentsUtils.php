<?php
	/**
	 * @copyright (C) 2016 - 2026 Holger Brandt IT Solutions
	 * @license GNU/GPL, see license.txt
	 * WP Mailster is free software; you can redistribute it and/or
	 * modify it under the terms of the GNU General Public License 2
	 * as published by the Free Software Foundation.
	 * 
	 * WP Mailster is distributed in the hope that it will be useful,
	 * but WITHOUT ANY WARRANTY; without even the implied warranty of
	 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	 * GNU General Public License for more details.
	 * 
	 * You should have received a copy of the GNU General Public License
	 * along with WP Mailster; if not, write to the Free Software
	 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA
	 * or see http://www.gnu.org/licenses/.
	 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Not the droids
}

class MstAttachmentsUtils
{

	public static function getDispositionType($dispositionStr){
		$dispositionStr = trim(strtoupper($dispositionStr));
		if($dispositionStr === 'ATTACHMENT'){
			return MstConsts::DISPOSITION_TYPE_ATTACH;
		}elseif($dispositionStr === 'INLINE'){
			return MstConsts::DISPOSITION_TYPE_INLINE;
		}
		return MstConsts::DISPOSITION_TYPE_ATTACH;
	}

    public static function storeAttachments($baseDir, $attachs){
        if(empty($attachs)){ return array(); }
        $convUtils = MstFactory::getConverterUtils();
        $uploads = wp_upload_dir();
        if(!empty($uploads['error']) || !wp_mkdir_p($uploads['path'])){
            throw new RuntimeException('Could not create attachment upload directory.');
        }

        // Keep the existing format: encoded names are metadata, physical files are inert.
        $mailDir = false;
        for($attempt = 0; $attempt < 10; $attempt++){
            $folder = 'wpmst-attachments-' . bin2hex(random_bytes(16));
            $candidate = rtrim($uploads['path'], '/\\') . '/' . $folder;
            if(@mkdir($candidate, 0755)){
                $mailDir = $candidate;
                break;
            }
        }
        if($mailDir === false){ throw new RuntimeException('Could not create a unique attachment directory.'); }

        $saved = array();
        $created = array();
        try {
            foreach(array_values($attachs) as $index => $attachment){
                $attachmentDir = $mailDir . '/' . $index;
                if(!@mkdir($attachmentDir, 0755)){ throw new RuntimeException('Could not create attachment directory.'); }
                $created[] = $attachmentDir;
                $filename = $convUtils->imapUtf8(rawurldecode($attachment['filename']));
                if($filename === ''){
                    $filename = apply_filters('wpmailster_email_processing_attachment_default_filename',
                        MstConsts::ATTACHMENT_NO_FILENAME_FOUND, $attachment);
                }
                $entry = (object)array(
                    'filename' => rawurlencode($filename),
                    'filepath' => rtrim($uploads['subdir'], '/') . '/' . $folder . '/' . $index,
                    'content_id' => $attachment['content_id'],
                    'disposition' => self::getDispositionType($attachment['disposition']),
                    'type' => $attachment['type'], 'subtype' => $attachment['subtype'],
                    'params' => $attachment['params'], 'success' => true
                );
                $bytes = @file_put_contents($attachmentDir . '/attachment.bin', $attachment['filedata']);
                if($bytes === false || $bytes !== strlen($attachment['filedata'])){
                    throw new RuntimeException('Could not store attachment completely.');
                }
                $saved[] = $entry;
            }
            return $saved;
        } catch (Throwable $e){
            // Nothing is registered yet, so all files created by this attempt are ours.
            foreach($created as $directory){
                @unlink($directory . '/attachment.bin');
                @rmdir($directory);
            }
            @rmdir($mailDir);
            throw new RuntimeException('Could not store all attachments; mailbox message retained.', 0, $e);
        }
    }

    // Used only for newly staged files when mail/attachment registration failed.
    public static function discardStoredAttachments($attachments){
        foreach($attachments as $attachment){
            if(!preg_match('~(?:^|/)wpmst-attachments-[a-f0-9]{32}/[0-9]+$~D', str_replace('\\', '/', $attachment->filepath))){ continue; }
            try {
                // Failed compensating database deletes must not destroy referenced files.
                if(self::hasAttachmentReferences($attachment)){ continue; }
                $path = self::getAttachmentAbsoluteFilePath($attachment);
                if($path !== false && !self::removeAttachmentFile($path)){
                    throw new RuntimeException('Could not remove staged attachment file.');
                }
            } catch (Throwable $e){
                MstFactory::getLogger()->error('Could not discard staged attachment; retained for recovery.');
            }
        }
    }

	public static function getAttachmentTypeString($type, $subtype){
		$log = MstFactory::getLogger();
		$mailUtils 	= MstFactory::getMailUtils();
		$typeStr 	= $mailUtils->getContentTypeString($type);
		$typeStr 	= trim(strtolower($typeStr)) . '/' . trim(strtolower($subtype));
		return $typeStr;
	}

	/**
	 * @param $mailId
	 * @param $attachs
	 */
    public static function saveAttachmentsInDB($mailId, $attachs){
        global $wpdb;
        if((int)$mailId < 1){ throw new RuntimeException('Cannot register attachments without a stored mail.'); }
        foreach($attachs as $attach){
            if(isset($attach->success) && !$attach->success){
                throw new RuntimeException('Cannot register an incomplete attachment.');
            }
            // Copy only attachment fields, never the source ID or internal state.
            $row = array('mail_id' => (int)$mailId);
            foreach(array('filename', 'filepath', 'content_id', 'disposition', 'type', 'subtype', 'params') as $field){
                $row[$field] = $attach->$field;
            }
            if($wpdb->insert($wpdb->prefix . 'mailster_attachments', $row) !== 1){
                throw new RuntimeException('Could not register attachment.');
            }
        }
        return true;
    }

	public static function copyAttachments2Mail($mailIdSource, $mailIdTarget){
		$log = MstFactory::getLogger();
		$log->debug('copyAttachments2Mail: copy attachments of mail '.$mailIdSource . ' to mail '.$mailIdTarget);
		$attachs = self::getAttachmentsOfMail($mailIdSource);
		$log->debug('copyAttachments2Mail: mail '.$mailIdSource . ' has '.count($attachs). ' attachments');
		self::saveAttachmentsInDB($mailIdTarget, $attachs);
	}

	public static function getAttachmentsOfMail($mailId){
		$log = MstFactory::getLogger();
		global $wpdb;
		$query = 'SELECT * from ' . $wpdb->prefix . 'mailster_attachments WHERE mail_id = \''.(int)$mailId.'\' ORDER BY id';
		$attachs = $wpdb->get_results( $query );
        if($wpdb->last_error !== '' || !is_array($attachs)){
            throw new RuntimeException('Could not read attachment records.');
        }
		return $attachs;
	}

	public static function getAttachment($attachId){
		$log = MstFactory::getLogger();
		global $wpdb;
		$query = 'SELECT * from ' . $wpdb->prefix . 'mailster_attachments WHERE id = \''.$attachId.'\'';

		$attach = $wpdb->get_row( $query );
		return $attach;
	}

    public static function getAttachmentRelativeFilePath($attachment){
        if(is_object($attachment)){
            $attachment = (array)$attachment;
        }
        if(!is_array($attachment) || empty($attachment['filepath']) || empty($attachment['filename'])){
            return false;
        }
        $folder = str_replace('\\', '/', $attachment['filepath']);
        if(preg_match('~[\x00-\x1f\x7f]|(?:^|/)\.\.?(?:/|$)~', $folder)){
            return false;
        }
        if(preg_match('~(?:^|/)wpmst-attachments-[a-f0-9]{32}/[0-9]+$~D', $folder)){
            $filename = 'attachment.bin';
        }else{
            // Old archives retain their existing layout, with no path traversal.
            $filename = $attachment['filename'];
            if(preg_match('~[\x00-\x1f\x7f/\\\\]~', $filename) || $filename === '.' || $filename === '..'){
                return false;
            }
        }
        return '/' . trim($folder, '/') . '/' . $filename;
    }

    public static function getAttachmentAbsoluteFilePath($attachment){
        $relative = self::getAttachmentRelativeFilePath($attachment);
        if($relative === false){
            return false;
        }
        $uploads = wp_get_upload_dir();
        $base = realpath($uploads['basedir']);
        if($base === false){
            return false;
        }
        $path = $base . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $resolved = realpath($path);
        if($resolved !== false && strpos($resolved, $base . DIRECTORY_SEPARATOR) !== 0){
            return false;
        }
        return $path;
    }

    public static function getAttachmentUrl($attachment){
        $relative = self::getAttachmentRelativeFilePath($attachment);
        if($relative === false){
            return false;
        }
        $uploads = wp_get_upload_dir();
        return rtrim($uploads['baseurl'], '/') . str_replace('%2F', '/', rawurlencode($relative));
    }

	public static function getAttachmentFileContents($attachment){
		$log = MstFactory::getLogger();
		$absolutePath = self::getAttachmentAbsoluteFilePath($attachment);
		if($absolutePath === false){
			return false;
		}

		if(!file_exists($absolutePath) || !is_readable($absolutePath)){
			$log->warning('Attachment file can not be read for archive/details view: ' . $absolutePath);
			return false;
		}

		return file_get_contents($absolutePath);
	}

    private static function hasAttachmentReferences($attachment, $excludeId = 0){
        global $wpdb;
        $modern = preg_match('~(?:^|/)wpmst-attachments-[a-f0-9]{32}/[0-9]+$~D', str_replace('\\', '/', $attachment->filepath));
        foreach(array('mailster_attachments', 'mailster_oa_attachments') as $table){
            $where = $wpdb->prepare('filepath = %s', $attachment->filepath);
            // Modern filenames are metadata; all names in this directory share one file.
            if(!$modern){ $where .= $wpdb->prepare(' AND filename = %s', $attachment->filename); }
            if($excludeId > 0 && $table === 'mailster_attachments'){ $where .= ' AND id <> ' . (int)$excludeId; }
            $reference = $wpdb->get_var('SELECT 1 FROM ' . $wpdb->prefix . $table . ' WHERE ' . $where . ' LIMIT 1');
            if($wpdb->last_error !== ''){ throw new RuntimeException('Could not check attachment references.'); }
            if($reference !== null){ return true; }
        }
        return false;
    }

    private static function removeAttachmentFile($path){
        if(file_exists($path) && (!is_file($path) || !@unlink($path))){ return false; }
        $directory = dirname($path);
        @rmdir($directory);
        // Historical per-attachment directories also sit below one per-message folder.
        if(ctype_digit(basename($directory))){ @rmdir(dirname($directory)); }
        return true;
    }

    public static function deleteAttachmentsOfMail($mailId, $removeEntryFromDB=true){
        global $wpdb;
        foreach(self::getAttachmentsOfMail((int)$mailId) as $attachment){
            if(!self::hasAttachmentReferences($attachment, $attachment->id)){
                $path = self::getAttachmentAbsoluteFilePath($attachment);
                if($path === false){
                    MstFactory::getLogger()->warning('Refusing to delete attachment with an invalid storage path');
                    return false;
                }
                if(!self::removeAttachmentFile($path)){ return false; }
            }
            if($removeEntryFromDB && $wpdb->delete($wpdb->prefix . 'mailster_attachments', array('id' => (int)$attachment->id), array('%d')) === false){
                return false;
            }
        }
        return true;
    }

}
