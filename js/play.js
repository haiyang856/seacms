var playerw='100%';//电脑端播放器宽度
var playerh='100%';//电脑端播放器高度
var mplayerw='100%';//手机端播放器宽度
var mplayerh='100%';//手机端播放器高度
var adsPage="https://www.seacms.net/api/loading.html";
var adsTime=3;
var jxAname="云播A";
var jxBname="云播B";
var jxCname="云播C";
var jxDname="云播 D";
var jxEname="云播E";
var jxFname="";
var jxGname="";
var jxHname="";
var jxIname="";
var jxAapi="https://www.ocplayer.com/?url=";
var jxBapi="https://jx.937937.online/?url=";
var jxCapi="https://z1.m1907.top/?jx=";
var jxDapi="https://jx.m3u8.tv/jiexi/?url=";
var jxEapi="https://jx.xymp4.cc/?url=";
var jxFapi="";
var jxGapi="";
var jxHapi="";
var jxIapi="";
var forcejx="dm";
var unforcejx="swf#iframe#url#xigua#ffhd#jjvod#yunpan";
var unforcejxARR = unforcejx.split('#');


function contains(arr, obj) {  
    var i = arr.length;  
    while (i--) {  
        if (arr[i] === obj) {  
            return true;  
        }  
    }  
    return false;  
}

function IsPC() {
    var userAgentInfo = navigator.userAgent;
    var Agents = ["Android", "iPhone",
                "SymbianOS", "Windows Phone",
                "iPad", "iPod"];
    var flag = true;
    for (var v = 0; v < Agents.length; v++) {
        if (userAgentInfo.indexOf(Agents[v]) > 0) {
            flag = false;
            break;
        }
    }
    return flag;
}
 
var flag = IsPC(); //true为PC端，false为手机端
if(flag==false)
{
	playerw=mplayerw;
	playerh=mplayerh;
}